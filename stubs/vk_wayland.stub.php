<?php

/** @generate-class-entries */

/** @not-serializable */
final class VkWaylandSurfaceCreateInfoKHR
{
    public ?object $pNext = null;

    public int $flags = 0;

    public int $display = 0;

    public int $surface = 0;
}

function vkCreateWaylandSurfaceKHR(VkInstance $instance, VkWaylandSurfaceCreateInfoKHR $pCreateInfo, int $pAllocator, ?VkSurfaceKHR &$pSurface): int {}
