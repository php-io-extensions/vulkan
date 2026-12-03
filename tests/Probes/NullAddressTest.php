<?php

declare(strict_types=1);

// Site vulkan-null-address (outcome 1): Vulkan reads or writes bytes at an address it is given:
// the size bytes of push constants and of a buffer update, and the texels of a host image copy
// region, and the Xlib Display an Xlib surface is made on. Address 0 is read or written through NULL.

beforeEach(fn () => requireProbeBuild());

it('refuses the address 0 where Vulkan reads or writes, which faults (SIGSEGV) without the refusal', function (string $code, string $message): void {
    $kept = vkProbe($code, null);
    if (preg_match('/^SKIPPED (.+)$/m', $kept['stdout'], $skipped)) {
        test()->markTestSkipped($skipped[1]);
    }
    $off = vkProbe($code, 'vulkan-null-address');

    expect($kept['signal'])->toBeNull()
        ->and($kept['stdout'])->toContain('REFUSED ValueError')
        ->and($kept['stdout'])->toContain($message)
        ->and($off['signal'])->toBeIn([PROBE_SIGSEGV, PROBE_SIGBUS]);
})->with([
    'vkCmdPushConstants' => ["\$cmd = commands();\nvkCmdPushConstants(\$cmd, flatLayout(), VK_SHADER_STAGE_FRAGMENT_BIT, 0, 16, 0);\nvkEndCommandBuffer(\$cmd);", 'must not be the address 0'],
    'vkCmdUpdateBuffer' => ["\$cmd = commands();\n[\$buffer] = hostBuffer(16, VK_BUFFER_USAGE_TRANSFER_DST_BIT);\nvkCmdUpdateBuffer(\$cmd, \$buffer, 0, 16, 0);\nvkEndCommandBuffer(\$cmd);", 'must not be the address 0'],
    'VkMemoryToImageCopy::$pHostPointer' => ["requireHostCopy();\n[, , \$device] = gpu();\n[\$image] = hostImage2D(64, 64, VK_IMAGE_USAGE_TRANSFER_DST_BIT);\n\$region = new VkMemoryToImageCopy();\n\$region->pHostPointer = 0;\n\$region->imageSubresource->aspectMask = VK_IMAGE_ASPECT_COLOR_BIT;\n\$region->imageSubresource->layerCount = 1;\n[\$region->imageExtent->width, \$region->imageExtent->height, \$region->imageExtent->depth] = [64, 64, 1];\n\$info = new VkCopyMemoryToImageInfo();\n\$info->dstImage = \$image;\n\$info->dstImageLayout = VK_IMAGE_LAYOUT_GENERAL;\n\$info->regionCount = 1;\n\$info->pRegions = [\$region];\nvkCopyMemoryToImage(\$device, \$info);", 'VkMemoryToImageCopy::$pHostPointer must not be the address 0'],
    'VkImageToMemoryCopy::$pHostPointer' => ["requireHostCopy();\n[, , \$device] = gpu();\n[\$image] = hostImage2D(64, 64, VK_IMAGE_USAGE_TRANSFER_SRC_BIT);\n\$region = new VkImageToMemoryCopy();\n\$region->pHostPointer = 0;\n\$region->imageSubresource->aspectMask = VK_IMAGE_ASPECT_COLOR_BIT;\n\$region->imageSubresource->layerCount = 1;\n[\$region->imageExtent->width, \$region->imageExtent->height, \$region->imageExtent->depth] = [64, 64, 1];\n\$info = new VkCopyImageToMemoryInfo();\n\$info->srcImage = \$image;\n\$info->srcImageLayout = VK_IMAGE_LAYOUT_GENERAL;\n\$info->regionCount = 1;\n\$info->pRegions = [\$region];\nvkCopyImageToMemory(\$device, \$info);", 'VkImageToMemoryCopy::$pHostPointer must not be the address 0'],
]);

it('refuses the address 0 as an Xlib Display, which faults (SIGSEGV) without the refusal', function (): void {
    if (! function_exists('vkCreateXlibSurfaceKHR')) {
        test()->markTestSkipped('vkCreateXlibSurfaceKHR is bound on Linux only');
    }
    $code = "\$info = new VkInstanceCreateInfo();\n\$info->enabledExtensionCount = 2;\n\$info->ppEnabledExtensionNames = [VK_KHR_SURFACE_EXTENSION_NAME, VK_KHR_XLIB_SURFACE_EXTENSION_NAME];\nvkCreateInstance(\$info, 0, \$instance);\n\$create = new VkXlibSurfaceCreateInfoKHR();\nvkCreateXlibSurfaceKHR(\$instance, \$create, 0, \$surface);";
    $kept = vkProbe($code, null);
    $off = vkProbe($code, 'vulkan-null-address');

    expect($kept['signal'])->toBeNull()
        ->and($kept['stdout'])->toContain('REFUSED ValueError')
        ->and($kept['stdout'])->toContain('VkXlibSurfaceCreateInfoKHR::$dpy must not be the address 0')
        ->and($off['signal'])->toBeIn([PROBE_SIGSEGV, PROBE_SIGBUS]);
});
