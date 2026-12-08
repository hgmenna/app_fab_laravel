<?php

use Symfony\Component\Process\Process;

it('documents named application classes contracts traits and methods', function () {
    $process = new Process([PHP_BINARY, dirname(__DIR__, 2).'/tools/check-documentation.php']);
    $process->run();
    expect($process->getExitCode())->toBe(0, $process->getOutput().$process->getErrorOutput());
    $report = json_decode($process->getOutput(), true, flags: JSON_THROW_ON_ERROR);
    expect($report['declarations'])->toBeGreaterThan(1000)->and($report['missing'])->toBe([]);
});
