<?php

/**
 * Entry point of the module. webtrees includes this file directly, so we register our own autoloader.
 */

declare(strict_types=1);

namespace Mitalteli\Webtrees\Module\SharedNoteStories;

spl_autoload_register(static function (string $class): void {
    $prefix = __NAMESPACE__ . '\\';

    if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
        return;
    }

    $file = __DIR__ . '/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

    if (is_file($file)) {
        require $file;
    }
});

return new SharedNoteStoriesModule();
