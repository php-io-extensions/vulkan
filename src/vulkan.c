/*
 * vulkan: 1:1 bindings of Vulkan. Handles keep their C names. Dropping the
 * last PHP reference does not destroy the native object.
 */

#include "runtime.h"

#include "ext/standard/info.h"
#include "../stubs/vk_constants_arginfo.h"

#include <dlfcn.h>
#include <stdlib.h>

vulkan_exports vulkan_dispatch;
static void *loader;

static void vulkan_open_loader(void)
{
    const char *path = getenv("VULKAN_LOADER_PATH");
    if (path && *path) {
        loader = dlopen(path, RTLD_NOW | RTLD_LOCAL);
    } else {
        /* dyld does not search Homebrew's prefix for a bare name. */
        static const char *const names[] = {
#ifdef __APPLE__
            "libvulkan.1.dylib", "/opt/homebrew/lib/libvulkan.1.dylib", "/usr/local/lib/libvulkan.1.dylib",
#else
            "libvulkan.so.1",
#endif
        };
        for (size_t i = 0; !loader && i < sizeof(names) / sizeof(*names); ++i) {
            loader = dlopen(names[i], RTLD_NOW | RTLD_LOCAL);
        }
    }
    if (!loader) return;

#define VK_LOAD(name) if (!(vulkan_dispatch.name = (PFN_##name)dlsym(loader, #name))) goto missing;
    VULKAN_EXPORTS(VK_LOAD)
#undef VK_LOAD
    return;
missing:
    vulkan_dispatch = (vulkan_exports){0};
    dlclose(loader);
    loader = NULL;
}

/* The same null entry point check protects optional Vulkan commands. */
static void ZEND_FASTCALL vulkan_unavailable(INTERNAL_FUNCTION_PARAMETERS)
{
    (void) return_value;
    vulkan_proc(NULL, get_active_function_name());
}

/* Install refusal handlers at module startup. A binding never calls a null function pointer. */
void vulkan_register_calls(const zend_function_entry *entries)
{
    if (loader) {
        zend_register_functions(NULL, entries, NULL, MODULE_PERSISTENT);
        return;
    }
    size_t n = 0;
    while (entries[n].fname) ++n;
    zend_function_entry *copy = pemalloc((n+1)*sizeof(*copy), 1);
    memcpy(copy, entries, (n+1)*sizeof(*copy));
    for (size_t i = 0; i < n; ++i) {
        copy[i].handler = vulkan_unavailable;
    }
    zend_register_functions(NULL, copy, NULL, MODULE_PERSISTENT);
    pefree(copy, 1);
}

PHP_MSHUTDOWN_FUNCTION(vulkan)
{
    if (loader) {
        dlclose(loader);
        loader = NULL;
    }
    return SUCCESS;
}

ZEND_DECLARE_MODULE_GLOBALS(vulkan)

static void vulkan_destroy_class_table(zval *zv)
{
	HashTable *table = Z_PTR_P(zv);

	zend_hash_destroy(table);
	pefree(table, 1);
}

static PHP_GINIT_FUNCTION(vulkan)
{
#if defined(COMPILE_DL_VULKAN) && defined(ZTS)
	ZEND_TSRMLS_CACHE_UPDATE();
#endif
	zend_hash_init(&vulkan_globals->classes, 16, NULL, vulkan_destroy_class_table, 1);
}

static PHP_GSHUTDOWN_FUNCTION(vulkan)
{
	zend_hash_destroy(&vulkan_globals->classes);
}

void vulkan_register_instance(int module_number);
void vulkan_register_memory(int module_number);
void vulkan_register_pipeline(int module_number);
void vulkan_register_command(int module_number);
void vulkan_register_surface(int module_number);
void vulkan_register_external(int module_number);
#ifdef VK_USE_PLATFORM_METAL_EXT
void vulkan_register_metal(int module_number);
#endif
#ifdef VK_USE_PLATFORM_XLIB_KHR
void vulkan_register_xlib(int module_number);
#endif
#ifdef VK_USE_PLATFORM_WAYLAND_KHR
void vulkan_register_wayland(int module_number);
#endif

PHP_MINIT_FUNCTION(vulkan)
{
	vulkan_open_loader();
	register_vk_constants_symbols(module_number);
#ifdef VULKAN_PROBES
	REGISTER_BOOL_CONSTANT("VULKAN_PROBES", true, CONST_PERSISTENT);
#endif
	vulkan_register_instance(module_number);
	vulkan_register_memory(module_number);
	vulkan_register_pipeline(module_number);
	vulkan_register_command(module_number);
	vulkan_register_surface(module_number);
	vulkan_register_external(module_number);
#ifdef VK_USE_PLATFORM_METAL_EXT
	vulkan_register_metal(module_number);
#endif
#ifdef VK_USE_PLATFORM_XLIB_KHR
	vulkan_register_xlib(module_number);
#endif
#ifdef VK_USE_PLATFORM_WAYLAND_KHR
	vulkan_register_wayland(module_number);
#endif

	return SUCCESS;
}

PHP_RINIT_FUNCTION(vulkan)
{
#if defined(COMPILE_DL_VULKAN) && defined(ZTS)
	ZEND_TSRMLS_CACHE_UPDATE();
#endif
	return SUCCESS;
}

PHP_MINFO_FUNCTION(vulkan)
{
	php_info_print_table_start();
	php_info_print_table_row(2, "vulkan support", "enabled");
	php_info_print_table_row(2, "Version", PHP_VULKAN_VERSION);
	php_info_print_table_end();
}

zend_module_entry vulkan_module_entry = {
	STANDARD_MODULE_HEADER,
	"vulkan",
	NULL,
	PHP_MINIT(vulkan),
	PHP_MSHUTDOWN(vulkan),
	PHP_RINIT(vulkan),
	NULL,
	PHP_MINFO(vulkan),
	PHP_VULKAN_VERSION,
	PHP_MODULE_GLOBALS(vulkan),
	PHP_GINIT(vulkan),
	PHP_GSHUTDOWN(vulkan),
	NULL,
	STANDARD_MODULE_PROPERTIES_EX
};

#ifdef COMPILE_DL_VULKAN
# ifdef ZTS
ZEND_TSRMLS_CACHE_DEFINE()
# endif
ZEND_GET_MODULE(vulkan)
#endif
