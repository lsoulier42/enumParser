# enumParser
php script to convert BaseEnum from Zel3s/enum to PHP 8 enum

## Usage

```sh
php enumParser.php [srcDir] [destDir]
# défaut : src/Enum/ -> src/NewEnum/
```

## Tests

```sh
php tests/run_tests.php
```

Le runner invoque le converteur via `PHP_BINARY` sur les fixtures de
`tests/fixtures/Enum/` et compare la sortie aux fichiers attendus de
`tests/fixtures/expected/`. Couvre : enum `string`/`int`, conversion des
constantes en `case`, `getValue`/`getAll`/`byValue`/`__toString`, suppression
des docblocks et de l'import `BaseEnum`, ainsi que les cas ignorés (enum déjà
PHP 8) et échoués (valeurs dupliquées).
