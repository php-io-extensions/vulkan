<?php

it('leaves the extension available when the runtime loader cannot open', function () {
    $program = <<<'CODE'
    try {
        vkGetInstanceProcAddr(null, 'vkCreateInstance');
    } catch (Error $error) {
        exit(str_contains($error->getMessage(), 'loader') ? 0 : 2);
    }
    exit(3);
    CODE;
    // CI loads the module with -d, which the child does not inherit.
    $module = dirname(__DIR__).'/modules/vulkan.so';
    $options = is_file($module) ? ['-n', '-d', 'extension='.$module] : [];
    $process = proc_open([PHP_BINARY, ...$options, '-r', $program], [], $pipes, null,
        [...getenv(), 'VULKAN_LOADER_PATH' => __DIR__.'/absent/library']);
    expect(proc_close($process))->toBe(0);
});
