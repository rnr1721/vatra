<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Filesystem\Filesystem;

require dirname(__DIR__).'/config/bootstrap.php';

// The container is cached without debug, so a cache from older code would hide new services.
(new Filesystem())->remove(dirname(__DIR__).'/var/cache/test');

// Every run starts with an empty database built by the real migrations.
$url = $_SERVER['DATABASE_URL'] ?? '';
if (str_starts_with($url, 'sqlite')) {
    array_map('unlink', glob(dirname(__DIR__).'/var/test.db*') ?: []);
}
$steps = [
    ['command' => 'doctrine:migrations:migrate', '--allow-no-migration' => true],
];
if (!str_starts_with($url, 'sqlite')) {
    // Rolling back to zero also proves that migrations are reversible.
    $steps[] = ['command' => 'doctrine:migrations:migrate', 'version' => 'first', '--allow-no-migration' => true];
    $steps[] = $steps[0];
}
foreach ($steps as $step) {
    // A new kernel for every step, as in life: Doctrine does not run the same migration twice in one process.
    $kernel = new Kernel('test', false);
    $app = new Application($kernel);
    $app->setAutoExit(false);
    $input = new ArrayInput($step);
    $input->setInteractive(false);
    $output = new BufferedOutput();
    if (0 !== $app->run($input, $output)) {
        fwrite(\STDERR, $output->fetch());
        exit(1);
    }
    $kernel->shutdown();
}
