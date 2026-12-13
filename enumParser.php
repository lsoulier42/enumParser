<?php

declare(strict_types=1);

/**
 * Convertit les classes héritant de BaseEnum (Zel3s/enum) en enums PHP 8.1+.
 *
 * Usage : php enumParser.php [dossierSource] [dossierDestination]
 * Défaut : src/Enum/ -> src/NewEnum/
 */

$srcDir  = $argv[1] ?? __DIR__ . '/src/Enum';
$destDir = $argv[2] ?? __DIR__ . '/src/NewEnum';

$excludedFiles = ['.', '..', 'BaseEnum.php'];

if (!is_dir($srcDir)) {
    fwrite(STDERR, "Erreur : dossier source introuvable : $srcDir\n");
    exit(1);
}

if (!is_dir($destDir) && !mkdir($destDir, 0777, true)) {
    fwrite(STDERR, "Erreur : impossible de créer le dossier de destination : $destDir\n");
    exit(1);
}

$files = scandir($srcDir);
if ($files === false) {
    fwrite(STDERR, "Erreur : impossible de lire le dossier source : $srcDir\n");
    exit(1);
}

$conversionCount = 0;
$skippedCount = 0;

foreach ($files as $file) {
    $path = $srcDir . DIRECTORY_SEPARATOR . $file;

    if (in_array($file, $excludedFiles, true) || !is_file($path)) {
        continue;
    }
    if (pathinfo($file, PATHINFO_EXTENSION) !== 'php') {
        continue;
    }

    $fileAsString = file_get_contents($path);
    if ($fileAsString === false) {
        fwrite(STDERR, "Erreur : impossible de lire $path\n");
        $skippedCount++;
        continue;
    }

    // Déjà un enum PHP 8 ?
    if (preg_match('/^\s*enum\s+[a-zA-Z_][a-zA-Z0-9_]*\s*[:{]/m', $fileAsString)) {
        echo "Skippé (déjà un enum PHP 8) : $file\n";
        $skippedCount++;
        continue;
    }

    try {
        $newFileAsString = convertToPhp8Enum($fileAsString);
    } catch (Exception $e) {
        fwrite(STDERR, "Échec [$file] : " . $e->getMessage() . "\n");
        $skippedCount++;
        continue;
    }

    $destPath = $destDir . DIRECTORY_SEPARATOR . $file;
    if (file_put_contents($destPath, $newFileAsString) === false) {
        fwrite(STDERR, "Erreur : impossible d'écrire $destPath\n");
        $skippedCount++;
        continue;
    }

    echo "Converti : $file\n";
    $conversionCount++;
}

echo "Terminé : $conversionCount converti(s), $skippedCount ignoré(s).\n";
exit(($conversionCount === 0 && $skippedCount > 0) ? 1 : 0);


/**
 * @param string $fileAsString
 * @return string
 * @throws Exception
 */
function convertToPhp8Enum(string $fileAsString): string
{
    $typeEnum = detectTypeEnum($fileAsString);
    changeClassType($fileAsString, $typeEnum);
    removeBaseEnumImport($fileAsString);
    replaceMethodByCase($fileAsString);
    replaceGetValue($fileAsString);
    replaceGetAll($fileAsString);
    replaceByValue($fileAsString);

    $lines = explode("\n", $fileAsString);
    foreach ($lines as $i => $line) {
        if (isPhpDocPattern($line)) {
            unset($lines[$i]);
        } elseif (isConstantLine($line)) {
            $converted = preg_replace(
                '/^([ \t]*)public const ([A-Z][A-Z0-9_]*)\s*=\s*(.*);/',
                '$1case $2 = $3;',
                $line
            );
            if ($converted === null) {
                throw new Exception("Erreur lors de la conversion de constante : " . trim($line));
            }
            $lines[$i] = $converted;
        } elseif (preg_match('/public function __toString\(\)/', $line)) {
            $converted = preg_replace(
                '/([ \t]*)public function __toString\(\)/',
                '$1public function trans()',
                $line
            );
            if ($converted === null) {
                throw new Exception("Erreur lors de la conversion de __toString()");
            }
            $lines[$i] = $converted;
        }
    }

    return implode("\n", $lines);
}

/**
 * Détecte le type de backing (string|int) et valide la cohérence des constantes.
 *
 * @param string $fileAsString
 * @return string
 * @throws Exception
 */
function detectTypeEnum(string $fileAsString): string
{
    if (!preg_match_all('/^[ \t]*public const\s+([A-Z][A-Z0-9_]*)\s*=\s*(.*);/m', $fileAsString, $matches)) {
        throw new Exception("Aucune constante public const trouvée");
    }

    $types  = [];
    $values = [];
    foreach ($matches[2] as $value) {
        $value = trim($value);

        if (preg_match('/^([\'"]).*\1$/s', $value)) {
            $types['string'] = true;
        } elseif (preg_match('/^-?\d+$/', $value)) {
            $types['int'] = true;
        } else {
            throw new Exception("Valeur de constante non littérale ou non supportée : $value");
        }

        if (in_array($value, $values, true)) {
            throw new Exception("Valeur de constante dupliquée : $value");
        }
        $values[] = $value;
    }

    if (count($types) > 1) {
        throw new Exception("Types de constantes mixtes (string et int) : enum non générable");
    }

    return array_key_first($types);
}

/**
 * @param string $fileAsString
 * @param string $typeEnum
 * @return void
 * @throws Exception
 */
function changeClassType(string &$fileAsString, string $typeEnum): void
{
    $pattern = "/(?:(final|abstract)\s+)?class\s+([a-zA-Z_][a-zA-Z0-9_]*)\s+extends\s+(?:\\\\[\w\\\\]*\\\\)?BaseEnum\b/";
    if (!preg_match($pattern, $fileAsString, $matches)) {
        throw new Exception("Aucune classe héritant de BaseEnum trouvée");
    }
    if (!empty($matches[1])) {
        throw new Exception("Modificateur « {$matches[1]} » non pris en charge (les enums ne peuvent être final/abstract)");
    }

    $result = preg_replace($pattern, "enum {$matches[2]}: $typeEnum", $fileAsString);
    if (!is_string($result)) {
        throw new Exception("Erreur lors du changement de type de classe");
    }
    $fileAsString = $result;
}

/**
 * Supprime l'import `use ...BaseEnum;` devenu inutile après conversion.
 *
 * @param string $fileAsString
 * @return void
 * @throws Exception
 */
function removeBaseEnumImport(string &$fileAsString): void
{
    $pattern = '/^[ \t]*use\s+\\\\?(?:[\\w\\\\]*\\\\)?BaseEnum[ \t]*;[ \t]*\r?\n?/m';
    $result = preg_replace($pattern, '', $fileAsString);
    if (!is_string($result)) {
        throw new Exception("Erreur lors de la suppression de l'import BaseEnum");
    }
    $fileAsString = $result;
}

/**
 * @param string $fileAsString
 * @return void
 * @throws Exception
 */
function replaceMethodByCase(string &$fileAsString): void
{
    $result = preg_replace('/self::([A-Z][A-Z0-9_]*)\(\)/', 'self::$1', $fileAsString);
    if (!is_string($result)) {
        throw new Exception("Erreur lors de la conversion des accès self::CONST()");
    }
    $fileAsString = $result;
}

/**
 * @param string $fileAsString
 * @return void
 * @throws Exception
 */
function replaceGetValue(string &$fileAsString): void
{
    $result = preg_replace('/\$(\w+)->getValue\(\)/', '$$1->value', $fileAsString);
    if (!is_string($result)) {
        throw new Exception('Erreur lors de la conversion de $variable->getValue()');
    }
    $result = preg_replace('/self::([A-Z][A-Z0-9_]*)->getValue\(\)/', 'self::$1->value', $result);
    if (!is_string($result)) {
        throw new Exception("Erreur lors de la conversion de self::CONST->getValue()");
    }
    $fileAsString = $result;
}

/**
 * @param string $fileAsString
 * @return void
 * @throws Exception
 */
function replaceGetAll(string &$fileAsString): void
{
    $result = preg_replace('/self::getAll\(\)/', 'self::cases()', $fileAsString);
    if (!is_string($result)) {
        throw new Exception("Erreur lors de la conversion de getAll()");
    }
    $fileAsString = $result;
}

/**
 * @param string $fileAsString
 * @return void
 * @throws Exception
 */
function replaceByValue(string &$fileAsString): void
{
    $result = preg_replace('/self::byValue\(\s*([^)]*?)\s*\)/', 'self::tryFrom($1)', $fileAsString);
    if (!is_string($result)) {
        throw new Exception("Erreur lors de la conversion de byValue()");
    }
    $fileAsString = $result;
}

/**
 * @param string $line
 * @return bool
 */
function isPhpDocPattern(string $line): bool
{
    return preg_match('/^\s*(\/\*\*|\*|\*\/)/', $line) === 1;
}

/**
 * @param string $line
 * @return bool
 */
function isConstantLine(string $line): bool
{
    return preg_match('/^[ \t]*public const\s+/', $line) === 1;
}