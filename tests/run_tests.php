<?php

declare(strict_types=1);

/**
 * Test runner pour enumParser.php.
 *
 * Usage : php tests/run_tests.php
 *
 * Utilise PHP_BINARY pour invoquer le converteur : fonctionne avec n'importe
 * quelle version de PHP 8.1+ sans configuration supplémentaire.
 */

$root        = dirname(__DIR__);
$converter   = $root . '/enumParser.php';
$fixturesIn  = __DIR__ . '/fixtures/Enum';
$expectedDir = __DIR__ . '/fixtures/expected';
$outDir      = sys_get_temp_dir() . '/enumParser_test_' . getmypid();

// Nettoyage préalable du dossier de sortie
if (is_dir($outDir)) {
    foreach (glob($outDir . '/*') ?: [] as $f) {
        unlink($f);
    }
    rmdir($outDir);
}
if (!is_dir($outDir) && !mkdir($outDir, 0777, true)) {
    fwrite(STDERR, "Impossible de créer $outDir\n");
    exit(1);
}

$cmd = sprintf(
    '%s %s %s %s 2>&1',
    escapeshellarg(PHP_BINARY),
    escapeshellarg($converter),
    escapeshellarg($fixturesIn),
    escapeshellarg($outDir)
);

$lines    = [];
$exitCode = 0;
exec($cmd, $lines, $exitCode);
echo implode("\n", $lines) . "\n\n";

$pass = 0;
$fail = 0;

// 1. Les fichiers attendus doivent être produits et correspondre exactement.
foreach (glob($expectedDir . '/*.php') ?: [] as $expectedFile) {
    $name       = basename($expectedFile);
    $actualFile = $outDir . '/' . $name;

    if (!is_file($actualFile)) {
        echo "FAIL  $name : fichier absent de la sortie\n";
        $fail++;
        continue;
    }

    $expected = file_get_contents($expectedFile);
    $actual   = file_get_contents($actualFile);

    if ($expected === $actual) {
        echo "PASS  $name\n";
        $pass++;
    } else {
        echo "FAIL  $name : divergence\n";
        echo "--- attendu ---\n$expected\n--- obtenu ---\n$actual\n";
        $fail++;
    }
}

// 2. Les fichiers invalides / déjà convertis ne doivent PAS être produits.
$shouldNotExist = ['AlreadyEnum.php', 'InvalidEnum.php'];
foreach ($shouldNotExist as $name) {
    if (is_file($outDir . '/' . $name)) {
        echo "FAIL  $name : aurait dû être ignoré/échoué mais est présent\n";
        $fail++;
    } else {
        echo "PASS  $name : correctement ignoré/échoué\n";
        $pass++;
    }
}

// Nettoyage
foreach (glob($outDir . '/*') ?: [] as $f) {
    unlink($f);
}
rmdir($outDir);

echo "\n$pass réussi(s), $fail échoué(s).\n";
exit($fail === 0 ? 0 : 1);