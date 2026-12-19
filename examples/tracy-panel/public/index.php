<?php

declare(strict_types=1);

require __DIR__ . '/../vendor/autoload.php';

// Tracy is enabled here, so it adds its bar to the HTML page below and collects the AJAX calls made from it
$configurator = App\Bootstrap::boot();

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) === '/') {
    readfile(__DIR__ . '/page.html');
    return;
}

$configurator->createContainer()
    ->getByType(Nette\Application\Application::class)
    ->run();
