<?php

declare(strict_types=1);

it('resets a descriptor pool: its sets are released, the pool stays and allocates again', function (): void {
    [, , $device] = gpu();
    $binding = new VkDescriptorSetLayoutBinding();
    $binding->descriptorType = VK_DESCRIPTOR_TYPE_STORAGE_BUFFER;
    $binding->descriptorCount = 1;
    $binding->stageFlags = VK_SHADER_STAGE_COMPUTE_BIT;
    $setInfo = new VkDescriptorSetLayoutCreateInfo();
    $setInfo->bindingCount = 1;
    $setInfo->pBindings = [$binding];
    vkCreateDescriptorSetLayout($device, $setInfo, 0, $setLayout);
    $size = new VkDescriptorPoolSize();
    $size->type = VK_DESCRIPTOR_TYPE_STORAGE_BUFFER;
    $size->descriptorCount = 1;
    $poolInfo = new VkDescriptorPoolCreateInfo();
    $poolInfo->maxSets = 1;
    $poolInfo->poolSizeCount = 1;
    $poolInfo->pPoolSizes = [$size];
    vkCreateDescriptorPool($device, $poolInfo, 0, $pool);
    $allocate = new VkDescriptorSetAllocateInfo();
    $allocate->descriptorPool = $pool;
    $allocate->descriptorSetCount = 1;
    $allocate->pSetLayouts = [$setLayout];

    expect(vkAllocateDescriptorSets($device, $allocate, $sets))->toBe(VK_SUCCESS)
        ->and($sets[0])->toBeInstanceOf(VkDescriptorSet::class);

    expect(vkResetDescriptorPool($device, $pool, 0))->toBe(VK_SUCCESS)
        ->and($sets[0]->pointer())->toBe(0)
        ->and(vkAllocateDescriptorSets($device, $allocate, $again))->toBe(VK_SUCCESS)
        ->and($again[0])->toBeInstanceOf(VkDescriptorSet::class)
        ->and($again[0])->not->toBe($sets[0])
        ->and(fn () => vkResetDescriptorPool($device, null, 0))->toThrow(TypeError::class);

    vkDestroyDescriptorPool($device, $pool, 0);
    vkDestroyDescriptorSetLayout($device, $setLayout, 0);
});
