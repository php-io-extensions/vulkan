#include "runtime.h"
#include "structs.h"

#ifdef VK_USE_PLATFORM_XLIB_KHR
#include "../stubs/vk_xlib_arginfo.h"

static zend_class_entry *vulkan_xlib_ce;

bool vk_VkXlibSurfaceCreateInfoKHR_from(zend_object *obj, void *raw, vulkan_scratch *scratch, HashTable *visited)
{
	VkXlibSurfaceCreateInfoKHR *dst = raw;
	uint64_t dpy, window;
	memset(dst, 0, sizeof(*dst));
	dst->sType = VK_STRUCTURE_TYPE_XLIB_SURFACE_CREATE_INFO_KHR;
	if (!vulkan_enter(obj, visited) || !vulkan_pnext(obj, &dst->pNext, scratch, visited)) return false;
	if (!vulkan_u32(obj, "flags", &dst->flags)) return false;
	if (!vulkan_u64(obj, "dpy", &dpy) || !vulkan_u64(obj, "window", &window)) return false;
	if (!vulkan_arg_address((zend_long) dpy, 0, "VkXlibSurfaceCreateInfoKHR::$dpy")) return false;
	dst->dpy = (Display *) (uintptr_t) dpy;
	dst->window = (Window) window;
	return true;
}
void vk_VkXlibSurfaceCreateInfoKHR_to(const void *raw, zval *rv) { (void) raw; object_init_ex(rv, vulkan_xlib_ce); }

void vulkan_register_xlib(int module_number)
{
	zend_register_functions(NULL, ext_functions, NULL, MODULE_PERSISTENT);
	vulkan_xlib_ce = register_class_VkXlibSurfaceCreateInfoKHR();
	vulkan_struct_setup(vulkan_xlib_ce);
	(void) module_number;
}

ZEND_FUNCTION(vkCreateXlibSurfaceKHR)
{
	zval *instance, *info, *out;
	zend_long allocator;
	uint64_t instance_value;
	VkXlibSurfaceCreateInfoKHR create;
	VkSurfaceKHR surface = VK_NULL_HANDLE;
	PFN_vkCreateXlibSurfaceKHR create_surface;
	vulkan_scratch scratch;
	VkResult result;
	zval boxed;
	ZEND_PARSE_PARAMETERS_START(4, 4) Z_PARAM_OBJECT(instance) Z_PARAM_OBJECT(info) Z_PARAM_LONG(allocator) Z_PARAM_ZVAL(out) ZEND_PARSE_PARAMETERS_END();
	if (!vulkan_handle_value(instance, vulkan_ce_VkInstance, 1, &instance_value)) RETURN_THROWS();
	create_surface = (PFN_vkCreateXlibSurfaceKHR) vkGetInstanceProcAddr((VkInstance) (uintptr_t) instance_value, "vkCreateXlibSurfaceKHR");
	if (!vulkan_proc((void (*)(void)) create_surface, "vkCreateXlibSurfaceKHR")) RETURN_THROWS();
	vulkan_scratch_init(&scratch);
	if (!vulkan_enter(Z_OBJ_P(info), NULL)) { vulkan_scratch_free(&scratch); RETURN_THROWS(); }
	{
		HashTable visited;
		zend_hash_init(&visited, 2, NULL, NULL, 0);
		if (!vk_VkXlibSurfaceCreateInfoKHR_from(Z_OBJ_P(info), &create, &scratch, &visited)) {
			zend_hash_destroy(&visited);
			vulkan_scratch_free(&scratch);
			RETURN_THROWS();
		}
		zend_hash_destroy(&visited);
	}
	result = create_surface((VkInstance) (uintptr_t) instance_value, &create, (const VkAllocationCallbacks *) (uintptr_t) allocator, &surface);
	vulkan_scratch_free(&scratch);
	if (result == VK_SUCCESS) vulkan_box(&boxed, (uint64_t) (uintptr_t) surface, vulkan_ce_VkSurfaceKHR, Z_OBJ_P(instance));
	else ZVAL_NULL(&boxed);
	vulkan_assign(out, &boxed);
	RETURN_LONG((zend_long) result);
}
#endif
