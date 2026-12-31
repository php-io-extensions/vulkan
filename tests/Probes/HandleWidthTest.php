<?php

declare(strict_types=1);

// Site vulkan-handle-width (outcome 1): a handle that is no pointer is 64 bits wide everywhere, and a PHP integer
// is 32 on a 32-bit PHP. pointer() would answer its low half, and Vulkan reads through the handle made from that.

beforeEach(fn () => requireProbeBuild());

it('refuses a handle wider than a PHP integer, whose low half is another address (SIGSEGV) without the refusal', function (): void {
    if (PHP_INT_SIZE === 8) {
        test()->markTestSkipped('every handle fits a 64-bit PHP integer');
    }
    $code = "[, , \$device] = gpu();\nvkCreateSemaphore(\$device, new VkSemaphoreCreateInfo(), 0, \$semaphore);\nvkDestroySemaphore(\$device, VkSemaphore::fromPointer(\$semaphore->pointer()), 0);";
    $kept = vkProbe($code, null);
    if (! str_contains($kept['stdout'], 'REFUSED')) {
        test()->markTestSkipped('this Vulkan implementation hands out handles that fit 32 bits');
    }
    $off = vkProbe($code, 'vulkan-handle-width');

    expect($kept['signal'])->toBeNull()
        ->and($kept['stdout'])->toContain('VkSemaphore handle does not fit a PHP integer')
        ->and($off['signal'])->toBeIn([PROBE_SIGSEGV, PROBE_SIGBUS]);
});
