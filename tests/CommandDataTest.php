<?php

declare(strict_types=1);

/*
 * The const void * data of vkCmdUpdateBuffer and vkCmdPushConstants (a string, an address, or a list of floats), and
 * vkCmdDrawIndirect and vkCmdExecuteCommands, read back from what the device wrote.
 */

/** The first $size bytes of $buffer, once what $cmd has recorded so far has run: $cmd is submitted and waited for. */
function bytesAfter(VkCommandBuffer $cmd, VkBuffer $buffer, int $size): string
{
    [$image] = hostImage2D(intdiv($size, 4), 1, VK_IMAGE_USAGE_TRANSFER_DST_BIT);
    $written = new VkMemoryBarrier();
    $written->srcAccessMask = VK_ACCESS_TRANSFER_WRITE_BIT;
    $written->dstAccessMask = VK_ACCESS_TRANSFER_READ_BIT;
    vkCmdPipelineBarrier($cmd, VK_PIPELINE_STAGE_TRANSFER_BIT, VK_PIPELINE_STAGE_TRANSFER_BIT, 0, 1, [$written], 0, [], 0, []);
    $region = new VkBufferImageCopy();
    $region->imageSubresource->aspectMask = VK_IMAGE_ASPECT_COLOR_BIT;
    $region->imageSubresource->layerCount = 1;
    [$region->imageExtent->width, $region->imageExtent->height, $region->imageExtent->depth] = [intdiv($size, 4), 1, 1];
    vkCmdCopyBufferToImage($cmd, $buffer, $image, VK_IMAGE_LAYOUT_GENERAL, 1, [$region]);
    submitAndWait($cmd);

    return hostRead($image, intdiv($size, 4), 1);
}

/** The address of a mapped host buffer that holds $bytes, put there by the device. */
function mappedBytes(string $bytes): int
{
    [, , $device] = gpu();
    [$buffer, $memory] = hostBuffer(strlen($bytes), VK_BUFFER_USAGE_TRANSFER_DST_BIT);
    $cmd = commands();
    vkCmdUpdateBuffer($cmd, $buffer, 0, strlen($bytes), $bytes);
    $written = new VkMemoryBarrier();
    $written->srcAccessMask = VK_ACCESS_TRANSFER_WRITE_BIT;
    $written->dstAccessMask = VK_ACCESS_HOST_READ_BIT;
    vkCmdPipelineBarrier($cmd, VK_PIPELINE_STAGE_TRANSFER_BIT, VK_PIPELINE_STAGE_HOST_BIT, 0, 1, [$written], 0, [], 0, []);
    submitAndWait($cmd);
    vkMapMemory($device, $memory, 0, VK_WHOLE_SIZE, 0, $address) === VK_SUCCESS || throw new RuntimeException('vkMapMemory');

    return $address;
}

/**
 * An 8 x 8 4x pass over the triangle (-1,-1), (1,-1), (-1,1), resolved and read back. $before records outside the
 * pass; $inside records in it, given what a draw needs, with the pass begun with $contents.
 *
 * @param Closure(VkCommandBuffer): void $before
 * @param Closure(VkCommandBuffer, array{VkRenderPass, VkFramebuffer, Closure(VkCommandBuffer): void, VkPipelineLayout}): void $inside
 */
function triangleDrawn(Closure $before, Closure $inside, int $contents = VK_SUBPASS_CONTENTS_INLINE): string
{
    requireHostCopy();
    [, , $device] = gpu();
    $pass = msaaRenderPass();
    $layout = flatLayout();
    $pipeline = flatPipeline($pass, $layout, true, VK_COMPARE_OP_ALWAYS, VK_STENCIL_OP_KEEP);
    [$msaa] = image2D(VK_FORMAT_R8G8B8A8_UNORM, 8, 8, VK_IMAGE_USAGE_COLOR_ATTACHMENT_BIT, VK_SAMPLE_COUNT_4_BIT);
    [$stencil] = image2D(stencilFormat(), 8, 8, VK_IMAGE_USAGE_DEPTH_STENCIL_ATTACHMENT_BIT, VK_SAMPLE_COUNT_4_BIT);
    [$resolved] = image2D(VK_FORMAT_R8G8B8A8_UNORM, 8, 8, VK_IMAGE_USAGE_COLOR_ATTACHMENT_BIT | VK_IMAGE_USAGE_TRANSFER_SRC_BIT);
    $info = new VkFramebufferCreateInfo();
    $info->renderPass = $pass;
    $info->attachmentCount = 3;
    $info->pAttachments = [
        view2D($msaa, VK_FORMAT_R8G8B8A8_UNORM, VK_IMAGE_ASPECT_COLOR_BIT),
        view2D($stencil, stencilFormat(), VK_IMAGE_ASPECT_DEPTH_BIT | VK_IMAGE_ASPECT_STENCIL_BIT),
        view2D($resolved, VK_FORMAT_R8G8B8A8_UNORM, VK_IMAGE_ASPECT_COLOR_BIT),
    ];
    [$info->width, $info->height, $info->layers] = [8, 8, 1];
    vkCreateFramebuffer($device, $info, 0, $framebuffer) === VK_SUCCESS || throw new RuntimeException('vkCreateFramebuffer');

    $points = pack('g6', -1.0, -1.0, 1.0, -1.0, -1.0, 1.0);
    [$vertices] = hostBuffer(strlen($points), VK_BUFFER_USAGE_VERTEX_BUFFER_BIT | VK_BUFFER_USAGE_TRANSFER_DST_BIT);
    [$readback] = hostBuffer(256, VK_BUFFER_USAGE_TRANSFER_DST_BIT | VK_BUFFER_USAGE_TRANSFER_SRC_BIT);

    $black = new VkClearValue();
    $black->color = new VkClearColorValue();
    $black->color->float32 = [0.0, 0.0, 0.0, 1.0];
    $zero = new VkClearValue();
    $zero->depthStencil = new VkClearDepthStencilValue();
    $begin = new VkRenderPassBeginInfo();
    $begin->renderPass = $pass;
    $begin->framebuffer = $framebuffer;
    [$begin->renderArea->extent->width, $begin->renderArea->extent->height] = [8, 8];
    $begin->clearValueCount = 3;
    $begin->pClearValues = [$black, $zero, $black];
    $bind = function (VkCommandBuffer $into) use ($pipeline, $vertices): void {
        $viewport = new VkViewport();
        [$viewport->width, $viewport->height, $viewport->maxDepth] = [8.0, 8.0, 1.0];
        $scissor = new VkRect2D();
        [$scissor->extent->width, $scissor->extent->height] = [8, 8];
        vkCmdBindPipeline($into, VK_PIPELINE_BIND_POINT_GRAPHICS, $pipeline);
        vkCmdSetViewport($into, 0, 1, [$viewport]);
        vkCmdSetScissor($into, 0, 1, [$scissor]);
        vkCmdBindVertexBuffers($into, 0, 1, [$vertices], [0]);
    };

    $cmd = commands();
    vkCmdUpdateBuffer($cmd, $vertices, 0, strlen($points), $points);
    $before($cmd);
    $updated = new VkMemoryBarrier();
    $updated->srcAccessMask = VK_ACCESS_TRANSFER_WRITE_BIT;
    $updated->dstAccessMask = VK_ACCESS_VERTEX_ATTRIBUTE_READ_BIT | VK_ACCESS_INDIRECT_COMMAND_READ_BIT;
    vkCmdPipelineBarrier($cmd, VK_PIPELINE_STAGE_TRANSFER_BIT, VK_PIPELINE_STAGE_VERTEX_INPUT_BIT | VK_PIPELINE_STAGE_DRAW_INDIRECT_BIT, 0, 1, [$updated], 0, [], 0, []);
    vkCmdBeginRenderPass($cmd, $begin, $contents);
    $inside($cmd, [$pass, $framebuffer, $bind, $layout]);
    vkCmdEndRenderPass($cmd);
    $copy = new VkBufferImageCopy();
    $copy->imageSubresource->aspectMask = VK_IMAGE_ASPECT_COLOR_BIT;
    $copy->imageSubresource->layerCount = 1;
    [$copy->imageExtent->width, $copy->imageExtent->height, $copy->imageExtent->depth] = [8, 8, 1];
    vkCmdCopyImageToBuffer($cmd, $resolved, VK_IMAGE_LAYOUT_TRANSFER_SRC_OPTIMAL, $readback, 1, [$copy]);

    return bytesAfter($cmd, $readback, 256);
}

it('writes a buffer from a list of floats as 32-bit floats in order, from the first size bytes of it', function (): void {
    [$buffer] = hostBuffer(16, VK_BUFFER_USAGE_TRANSFER_DST_BIT | VK_BUFFER_USAGE_TRANSFER_SRC_BIT);
    $cmd = commands();
    vkCmdUpdateBuffer($cmd, $buffer, 0, 16, [1.5, -2.0, 3, 0.25, 'past the size']);

    expect(bytesAfter($cmd, $buffer, 16))->toBe(pack('g4', 1.5, -2.0, 3.0, 0.25));
});

it('writes a buffer from an int address', function (): void {
    $address = mappedBytes('sixteen bytes!!!');
    [$buffer] = hostBuffer(16, VK_BUFFER_USAGE_TRANSFER_DST_BIT | VK_BUFFER_USAGE_TRANSFER_SRC_BIT);
    $cmd = commands();
    vkCmdUpdateBuffer($cmd, $buffer, 0, 16, $address);

    expect(bytesAfter($cmd, $buffer, 16))->toBe('sixteen bytes!!!');
});

it('pushes constants given as a list of floats or as an address', function (Closure $data): void {
    $values = $data();
    $pixels = triangleDrawn(fn () => null, function (VkCommandBuffer $cmd, array $draw) use ($values): void {
        [, , $bind, $layout] = $draw;
        $bind($cmd);
        vkCmdPushConstants($cmd, $layout, VK_SHADER_STAGE_FRAGMENT_BIT, 0, 16, $values);
        vkCmdDraw($cmd, 3, 1, 0, 0);
    });

    expect(pixelAt($pixels, 1, 1))->toBe('00ff00ff')->and(pixelAt($pixels, 6, 6))->toBe('000000ff');
})->with([
    'a list of floats' => [fn () => [0.0, 1.0, 0.0, 1.0]],
    'an address' => [fn () => mappedBytes(pack('g4', 0.0, 1.0, 0.0, 1.0))],
]);

it('refuses data shorter than its size, and data that is neither form', function (mixed $data, string $class, string $message): void {
    $cmd = commands();
    [$buffer] = hostBuffer(16, VK_BUFFER_USAGE_TRANSFER_DST_BIT);

    expect(fn () => vkCmdUpdateBuffer($cmd, $buffer, 0, 16, $data))->toThrow($class, $message)
        ->and(fn () => vkCmdPushConstants($cmd, flatLayout(), VK_SHADER_STAGE_FRAGMENT_BIT, 0, 16, $data))->toThrow($class, $message);
})->with([
    'a short string' => ['abc', ValueError::class, 'holds 3 bytes, fewer than the 16 Vulkan reads'],
    'a short list' => [[1.0, 2.0, 3.0], ValueError::class, 'holds 12 bytes, fewer than the 16 Vulkan reads'],
    'a list holding a string' => [[1.0, 2.0, 'three', 4.0], TypeError::class, 'must be a list of float'],
    'null' => [null, TypeError::class, 'must be of type array, null given'],
]);

it('draws with the counts vkCmdDrawIndirect reads from a buffer', function (int $instances, string $inside): void {
    [$indirect] = hostBuffer(16, VK_BUFFER_USAGE_INDIRECT_BUFFER_BIT | VK_BUFFER_USAGE_TRANSFER_DST_BIT);
    $pixels = triangleDrawn(
        // VkDrawIndirectCommand: vertexCount, instanceCount, firstVertex, firstInstance
        fn (VkCommandBuffer $cmd) => vkCmdUpdateBuffer($cmd, $indirect, 0, 16, pack('V4', 3, $instances, 0, 0)),
        function (VkCommandBuffer $cmd, array $draw) use ($indirect): void {
            [, , $bind, $layout] = $draw;
            $bind($cmd);
            vkCmdPushConstants($cmd, $layout, VK_SHADER_STAGE_FRAGMENT_BIT, 0, 16, [1.0, 0.0, 0.0, 1.0]);
            vkCmdDrawIndirect($cmd, $indirect, 0, 1, 16);
        },
    );

    expect(pixelAt($pixels, 1, 1))->toBe($inside)->and(pixelAt($pixels, 6, 6))->toBe('000000ff');
})->with([
    'one instance' => [1, 'ff0000ff'],
    'no instance' => [0, '000000ff'],
]);

it('runs a secondary command buffer in a render pass with vkCmdExecuteCommands', function (): void {
    [, , $device, , $family] = gpu();
    $poolInfo = new VkCommandPoolCreateInfo();
    $poolInfo->queueFamilyIndex = $family;
    vkCreateCommandPool($device, $poolInfo, 0, $pool) === VK_SUCCESS || throw new RuntimeException('vkCreateCommandPool');
    $allocate = new VkCommandBufferAllocateInfo();
    $allocate->commandPool = $pool;
    $allocate->level = VK_COMMAND_BUFFER_LEVEL_SECONDARY;
    $allocate->commandBufferCount = 1;
    vkAllocateCommandBuffers($device, $allocate, $secondaries) === VK_SUCCESS || throw new RuntimeException('vkAllocateCommandBuffers');

    $pixels = triangleDrawn(fn () => null, function (VkCommandBuffer $cmd, array $draw) use ($secondaries): void {
        [$pass, $framebuffer, $bind, $layout] = $draw;
        $inheritance = new VkCommandBufferInheritanceInfo();
        $inheritance->renderPass = $pass;
        $inheritance->framebuffer = $framebuffer;
        $begin = new VkCommandBufferBeginInfo();
        $begin->flags = VK_COMMAND_BUFFER_USAGE_RENDER_PASS_CONTINUE_BIT;
        $begin->pInheritanceInfo = $inheritance;
        vkBeginCommandBuffer($secondaries[0], $begin) === VK_SUCCESS || throw new RuntimeException('vkBeginCommandBuffer');
        $bind($secondaries[0]);
        vkCmdPushConstants($secondaries[0], $layout, VK_SHADER_STAGE_FRAGMENT_BIT, 0, 16, [0.0, 0.0, 1.0, 1.0]);
        vkCmdDraw($secondaries[0], 3, 1, 0, 0);
        vkEndCommandBuffer($secondaries[0]) === VK_SUCCESS || throw new RuntimeException('vkEndCommandBuffer');
        vkCmdExecuteCommands($cmd, 1, $secondaries);
    }, VK_SUBPASS_CONTENTS_SECONDARY_COMMAND_BUFFERS);

    expect(pixelAt($pixels, 1, 1))->toBe('0000ffff')->and(pixelAt($pixels, 6, 6))->toBe('000000ff');

    vkDeviceWaitIdle($device);
    vkDestroyCommandPool($device, $pool, 0);
});

it('refuses a command buffer count past its list, and a list holding something else', function (): void {
    $cmd = commands();

    expect(fn () => vkCmdExecuteCommands($cmd, 2, [commands()]))->toThrow(ValueError::class, 'must not pass the length of argument #3 ($pCommandBuffers)')
        ->and(fn () => vkCmdExecuteCommands($cmd, 1, [new VkClearRect()]))->toThrow(TypeError::class);
});
