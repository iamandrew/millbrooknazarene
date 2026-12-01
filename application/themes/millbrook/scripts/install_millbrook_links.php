<?php

use Concrete\Core\Package\PackageService;
use Concrete\Core\Support\Facade\Application;

$app = Application::getFacadeApplication();
$output = isset($this) && isset($this->output) ? $this->output : null;
$say = static function (string $message) use ($output): void {
    if ($output) {
        $output->writeln($message);
    } else {
        echo $message . PHP_EOL;
    }
};

$packageDir = DIR_BASE . '/packages/millbrook_links';
$vendorAutoload = $packageDir . '/vendor/autoload.php';
if (!is_file($vendorAutoload)) {
    $composerJson = $packageDir . '/composer.json';
    if (is_file($composerJson)) {
        $say('<info>Installing millbrook_links Composer dependencies…</info>');
        $cmd = 'composer install --working-dir=' . escapeshellarg($packageDir) . ' --no-dev --optimize-autoloader 2>&1';
        exec($cmd, $composerOutput, $composerStatus);
        foreach ($composerOutput as $line) {
            $say($line);
        }
        if ($composerStatus !== 0 || !is_file($vendorAutoload)) {
            $say('<error>Could not install packages/millbrook_links vendor dependencies.</error>');
            return;
        }
    } else {
        $say('<error>Missing packages/millbrook_links/composer.json</error>');
        return;
    }
}

$service = $app->make(PackageService::class);
$existing = $service->getByHandle('millbrook_links');
if ($existing) {
    $controller = $existing->getController();
    $controller->upgrade();
    $say('<info>Upgraded package millbrook_links</info>');
    return;
}

/** @var \Concrete\Core\Package\Package|null $pkg */
$pkg = $service->getClass('millbrook_links');
if (!$pkg) {
    $say('<error>Could not load package millbrook_links</error>');
    return;
}

$service->install($pkg, []);
$say('<info>Installed package millbrook_links</info>');
