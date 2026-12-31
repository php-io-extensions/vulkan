PHP_ARG_ENABLE([vulkan],
  [whether to enable vulkan support],
  [AS_HELP_STRING([--enable-vulkan], [Enable the Vulkan bindings])],
  [no])

PHP_ARG_ENABLE([vulkan-probes],
  [whether to build the vulkan probe switch],
  [AS_HELP_STRING([--enable-vulkan-probes],
    [Build the VULKAN_PROBE_OFF switch that tests/Probes drives: env VULKAN_PROBE_OFF=<site id> turns that kept refusal off. Never for a release build])],
  [no],
  [no])

if test "$PHP_VULKAN" != "no"; then
  if test "$PHP_VULKAN_PROBES" != "no"; then
    AC_DEFINE([VULKAN_PROBES], [1], [Kept refusal sites can be turned off through env VULKAN_PROBE_OFF])
  fi
  AC_ARG_VAR([VULKAN_CFLAGS], [include flags for Vulkan headers])
  dnl Apple's compiler does not search Homebrew's prefix by itself.
  case $host_os in
    darwin*)
      if test -z "$VULKAN_CFLAGS"; then
        for vulkan_prefix in /opt/homebrew /usr/local; do
          if test -f "$vulkan_prefix/opt/vulkan-headers/include/vulkan/vulkan.h"; then
            VULKAN_CFLAGS="-I$vulkan_prefix/opt/vulkan-headers/include"
            break
          fi
        done
      fi
      ;;
  esac
  PHP_EVAL_INCLINE([$VULKAN_CFLAGS])

  dnl stubs/vk_constants.stub.php is generated from vulkan_core.h header 309 (1.4.309): an
  dnl older header lacks enumerators the constants table names, and vulkan.pc only reports the
  dnl loader's version, so the header is checked on its own.
  vulkan_saved_CPPFLAGS=$CPPFLAGS
  CPPFLAGS="$CPPFLAGS $VULKAN_CFLAGS"
  AC_MSG_CHECKING([for Vulkan header 309 (1.4.309) or newer])
  AC_COMPILE_IFELSE([AC_LANG_PROGRAM([[
#include <vulkan/vulkan.h>
#if VK_HEADER_VERSION < 309
#error Vulkan header older than 309
#endif
  ]], [[]])],
    [AC_MSG_RESULT([yes])],
    [AC_MSG_RESULT([no])
     AC_MSG_ERROR([ext-vulkan needs Vulkan headers 1.4.309 or newer: Debian Trixie libvulkan-dev, Homebrew vulkan-headers, or KhronosGroup/Vulkan-Headers installed over an older distribution header])])
  CPPFLAGS=$vulkan_saved_CPPFLAGS
  case $host_os in
    linux*) PHP_ADD_LIBRARY([dl],, [VULKAN_SHARED_LIBADD]) ;;
  esac

  VULKAN_SOURCES="src/vulkan.c src/runtime.c src/structs.c src/vk_instance.c src/vk_memory.c src/vk_pipeline.c src/vk_command.c src/vk_surface.c src/vk_external.c"
  VULKAN_CFLAGS_EXTRA="-DZEND_ENABLE_STATIC_TSRMLS_CACHE=1"
  case $host_os in
    darwin*)
      VULKAN_SOURCES="$VULKAN_SOURCES src/vk_metal.c"
      VULKAN_CFLAGS_EXTRA="$VULKAN_CFLAGS_EXTRA -DVK_USE_PLATFORM_METAL_EXT"
      ;;
    linux*)
      dnl vulkan_xlib.h and vulkan_wayland.h name Xlib's and libwayland-client's types: their
      dnl headers are needed, their libraries are not (the create calls come from
      dnl vkGetInstanceProcAddr).
      PKG_CHECK_MODULES([VULKAN_X11], [x11], [],
        [AC_MSG_ERROR([ext-vulkan needs the Xlib headers: Debian libx11-dev])])
      PKG_CHECK_MODULES([VULKAN_WAYLAND], [wayland-client], [],
        [AC_MSG_ERROR([ext-vulkan needs the Wayland client headers: Debian libwayland-dev])])
      PHP_EVAL_INCLINE([$VULKAN_X11_CFLAGS $VULKAN_WAYLAND_CFLAGS])
      VULKAN_SOURCES="$VULKAN_SOURCES src/vk_xlib.c src/vk_wayland.c"
      VULKAN_CFLAGS_EXTRA="$VULKAN_CFLAGS_EXTRA -DVK_USE_PLATFORM_XLIB_KHR -DVK_USE_PLATFORM_WAYLAND_KHR"
      ;;
  esac

  PHP_SUBST([VULKAN_SHARED_LIBADD])
  PHP_NEW_EXTENSION([vulkan], [$VULKAN_SOURCES], [$ext_shared],, [$VULKAN_CFLAGS_EXTRA])
  PHP_ADD_BUILD_DIR([$ext_builddir/src])
fi
