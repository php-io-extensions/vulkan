<?php

/** @generate-class-entries */

/** @not-serializable */
final class VkXlibSurfaceCreateInfoKHR
{
    public ?object $pNext = null;

    public int $flags = 0;

    public int $dpy = 0;

    public int $window = 0;
}

function vkCreateXlibSurfaceKHR(VkInstance $instance, VkXlibSurfaceCreateInfoKHR $pCreateInfo, int $pAllocator, ?VkSurfaceKHR &$pSurface): int {}
