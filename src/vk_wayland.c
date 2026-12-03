#include "runtime.h"
#include "structs.h"

#ifdef VK_USE_PLATFORM_WAYLAND_KHR
#include "../stubs/vk_wayland_arginfo.h"

static zend_class_entry *vulkan_wayland_ce;

bool vk_VkWaylandSurfaceCreateInfoKHR_from(zend_object *obj, void *raw, vulkan_scratch *scratch, HashTable *visited)
{
	VkWaylandSurfaceCreateInfoKHR *dst = raw;
	uint64_t display, surface;
	memset(dst, 0, sizeof(*dst));
	dst->sType = VK_STRUCTURE_TYPE_WAYLAND_SURFACE_CREATE_INFO_KHR;
	if (!vulkan_enter(obj, visited) || !vulkan_pnext(obj, &dst->pNext, scratch, visited)) return false;
	if (!vulkan_u32(obj, "flags", &dst->flags)) return false;
	if (!vulkan_u64(obj, "display", &display) || !vulkan_u64(obj, "surface", &surface)) return false;
	dst->display = (struct wl_display *) (uintptr_t) display;
	dst->surface = (struct wl_surface *) (uintptr_t) surface;
	return true;
}
void vk_VkWaylandSurfaceCreateInfoKHR_to(const void *raw, zval *rv) { (void) raw; object_init_ex(rv, vulkan_wayland_ce); }

void vulkan_register_wayland(int module_number)
{
	zend_register_functions(NULL, ext_functions, NULL, MODULE_PERSISTENT);
	vulkan_wayland_ce = register_class_VkWaylandSurfaceCreateInfoKHR();
	vulkan_struct_setup(vulkan_wayland_ce);
	(void) module_number;
}

ZEND_FUNCTION(vkCreateWaylandSurfaceKHR)
{
	zval *instance, *info, *out;
	zend_long allocator;
	uint64_t instance_value;
	VkWaylandSurfaceCreateInfoKHR create;
	VkSurfaceKHR surface = VK_NULL_HANDLE;
	PFN_vkCreateWaylandSurfaceKHR create_surface;
	vulkan_scratch scratch;
	VkResult result;
	zval boxed;
	ZEND_PARSE_PARAMETERS_START(4, 4) Z_PARAM_OBJECT(instance) Z_PARAM_OBJECT(info) Z_PARAM_LONG(allocator) Z_PARAM_ZVAL(out) ZEND_PARSE_PARAMETERS_END();
	if (!vulkan_handle_value(instance, vulkan_ce_VkInstance, 1, &instance_value)) RETURN_THROWS();
	create_surface = (PFN_vkCreateWaylandSurfaceKHR) vkGetInstanceProcAddr((VkInstance) (uintptr_t) instance_value, "vkCreateWaylandSurfaceKHR");
	if (!vulkan_proc((void (*)(void)) create_surface, "vkCreateWaylandSurfaceKHR")) RETURN_THROWS();
	vulkan_scratch_init(&scratch);
	if (!vulkan_enter(Z_OBJ_P(info), NULL)) { vulkan_scratch_free(&scratch); RETURN_THROWS(); }
	{
		HashTable visited;
		zend_hash_init(&visited, 2, NULL, NULL, 0);
		if (!vk_VkWaylandSurfaceCreateInfoKHR_from(Z_OBJ_P(info), &create, &scratch, &visited)) {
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
