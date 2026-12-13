# enumParser

Script CLI qui convertit des classes d'« enums simulés » — des classes
héritant d'une classe de base nommée `BaseEnum`, porteuses de `public const`
scalaires et utilisant des méthodes utilitaires (`getValue()`, `getAll()`,
`byValue()`, `__toString()`) — en **enums natifs PHP 8.1+**.

Avant PHP 8.1, on simulait les enums avec des classes et des constantes.
PHP 8.1 apporte de vrais enums (`enum`, `case`, valeurs backing, `tryFrom()`,
`cases()`, …), rendant ce motif superflu. `enumParser` automatise la
migration : il lit vos fichiers d'enums, applique les conversions et écrit le
résultat dans un dossier de destination, **sans jamais modifier les fichiers
source**.

## Prérequis

- **PHP ≥ 8.1** pour le code généré (les enums natifs sont une fonctionnalité
  de PHP 8.1).
- Le script lui-même tourne avec PHP ≥ 7.3 (il utilise `array_key_first`).
- Aucune dépendance externe : un seul fichier PHP, pas de `composer`.

## Utilisation

```sh
php enumParser.php [dossierSource] [dossierDestination]
```

- `dossierSource` : dossier contenant les classes à convertir.
- `dossierDestination` : dossier de sortie, **créé s'il n'existe pas**.

Par défaut : `src/Enum/` → `src/NewEnum/`. Attention, ces chemins par défaut
sont relatifs au **dossier du script** (`__DIR__`), pas au répertoire courant.

Chaque fichier est écrit dans la destination **avec le même nom** ; un fichier
déjà présent y est écrasé. Les sources ne sont jamais touchées : la
conversion est réversible et relançable sans risque.

Exemple de sortie :

```sh
php enumParser.php src/Enum src/NewEnum
Converti : StatusEnum.php
Converti : LevelEnum.php
Skippé (déjà un enum PHP 8) : AlreadyEnum.php
Échec [InvalidEnum.php] : Valeur de constante dupliquée : 'dup'
Terminé : 2 converti(s), 2 ignoré(s).
```

Les messages d'avancement vont sur `stdout`, les erreurs sur `stderr`.

### Codes de sortie

| Code | Signification |
|------|---------------|
| `0`  | Au moins un fichier converti (quel que soit le nombre d'ignorés) — ou aucun fichier converti **et** aucun fichier ignoré/échoué (ex. dossier source vide). |
| `1`  | Dossier source introuvable, dossier de destination non créable ou illisible, **ou** aucune conversion effectuée avec au moins un fichier ignoré/échoué. |

## Conversions effectuées

| Code source (classe `BaseEnum`) | Code généré (enum PHP 8.1) |
|---------------------------------|----------------------------|
| `class Foo extends BaseEnum` | `enum Foo: string` ou `enum Foo: int` — le *backing type* est déduit des constantes |
| `use …\BaseEnum;` | supprimé |
| `public const FOO = 'x';` | `case FOO = 'x';` |
| `self::FOO()` | `self::FOO` |
| `$variable->getValue()` | `$variable->value` |
| `self::FOO->getValue()` | `self::FOO->value` |
| `self::getAll()` | `self::cases()` |
| `self::byValue($v)` | `self::tryFrom($v)` |
| `public function __toString()` | `public function trans()` |
| Docblocks `/** … */` | supprimés |

Les autres méthodes de la classe (ex. `byCode()`, `find()`) sont **conservées
telles quelles** : seuls les appels reconnus dans le tableau ci-dessus sont
réécrits. `BaseEnum` est reconnu quel que soit son namespace
(`use App\Core\BaseEnum;`, `use \Vendor\Package\BaseEnum;`, …).

## Exemple

**Avant** (`tests/fixtures/Enum/StatusEnum.php`) :

```php
<?php

namespace App\Enums;

use Zel3s\Enum\BaseEnum;
use App\Helper;

/**
 * Statuts possibles.
 */
class StatusEnum extends BaseEnum
{
    public const ACTIVE = 'active';
    public const INACTIVE = 'inactive';
    public const PENDING_2 = 'pending';

    public function __toString(): string
    {
        return $this->getValue();
    }

    public static function all(): array
    {
        return self::getAll();
    }

    public static function find(string $value): ?self
    {
        return self::byValue($value) ?? self::byValue($value);
    }

    public static function label(): string
    {
        return self::ACTIVE()->getValue();
    }
}
```

**Après** (`tests/fixtures/expected/StatusEnum.php`) :

```php
<?php

namespace App\Enums;

use App\Helper;

enum StatusEnum: string
{
    case ACTIVE = 'active';
    case INACTIVE = 'inactive';
    case PENDING_2 = 'pending';

    public function trans(): string
    {
        return $this->value;
    }

    public static function all(): array
    {
        return self::cases();
    }

    public static function find(string $value): ?self
    {
        return self::tryFrom($value) ?? self::tryFrom($value);
    }

    public static function label(): string
    {
        return self::ACTIVE->value;
    }
}
```

Cet exemple illustre toutes les conversions : import `BaseEnum` supprimé,
docblock supprimé, `use App\Helper` conservé, constantes converties en `case`,
`__toString()` → `trans()`, `getValue()` → `value`, `getAll()` → `cases()`,
`byValue()` → `tryFrom()`, `ACTIVE()` → `ACTIVE`.

## Validation et cas rejetés

Un fichier est **ignoré** (sans erreur) dans ces cas :

- déjà un `enum` PHP 8 (détection par regex en début de ligne) ;
- le fichier `BaseEnum.php` lui-même ;
- les répertoires et les fichiers dont l'extension n'est pas `.php`.

Un fichier est **échoué** (conversion annulée, message d'erreur sur `stderr`
préfixé du nom du fichier) si :

- aucune constante `public const` n'est trouvée ;
- une valeur de constante n'est pas un littéral `string` ou `int` supporté ;
- deux constantes ont la **même valeur** (interdit par les enums PHP) ;
- les valeurs mélangent `string` et `int` (un enum n'a qu'un seul backing
  type) ;
- aucune classe `extends BaseEnum` n'est trouvée ;
- la classe est `final` ou `abstract` (les enums PHP sont implicitement
  `final`, le modificateur est donc refusé).

Chaque fichier échoué est compté comme ignoré dans le résumé final.

## Structure du projet

```
enumParser/
├── enumParser.php            # le convertisseur CLI
├── tests/
│   ├── run_tests.php         # runner de tests
│   └── fixtures/
│       ├── Enum/             # fichiers d'entrée (StatusEnum, LevelEnum,
│       │                     # AlreadyEnum, InvalidEnum)
│       └── expected/         # sorties attendues (StatusEnum, LevelEnum)
├── LICENSE                   # MIT
└── README.md
```

## Tests

```sh
php tests/run_tests.php
```

Le runner :

1. invoque le convertisseur via `PHP_BINARY` (aucune configuration
   supplémentaire nécessaire) sur les fixtures de `tests/fixtures/Enum/`,
   avec une sortie vers un dossier temporaire ;
2. compare **octet pour octet** chaque fichier produit avec son attendu dans
   `tests/fixtures/expected/` (`StatusEnum.php`, `LevelEnum.php`) ;
3. vérifie que les fichiers ignorés/échoués (`AlreadyEnum.php`,
   `InvalidEnum.php`) ne sont **pas** produits ;
4. nettoie le dossier temporaire.

Chaque cas est affiché `PASS`/`FAIL`, avec un diff en cas de divergence.
Code de sortie : `0` si tous les tests passent, `1` sinon.

## Limitations

- **Conversion textuelle (regex)** : le script ne parse pas le PHP et ne
  vérifie pas que le code généré compile. Seuls les motifs du tableau
  « Conversions effectuées » sont reconnus ; tout autre usage de `BaseEnum`
  n'est pas pris en charge.
- **Dossier plat uniquement** : les sous-dossiers du dossier source ne sont
  pas récursivement explorés.
- **Seules les constantes `public const` sont reconnues** ; les `const` ou
  `private/protected const` ne sont pas converties en `case`.
- **Backing type `string`/`int` uniquement**, et uniforme au sein d'un même
  fichier.
- **Propriétés non détectées** : PHP interdit les propriétés dans les enums
  (`Enum X cannot include properties`). Le convertisseur ne vérifie pas ce
  point : une classe source avec des propriétés produira du code invalide.
- **`implements` non détecté** : PHP interdit aux enums d'implémenter des
  interfaces. Une classe source `extends BaseEnum implements …` produira du
  code invalide.
- **Sémantique de `__toString()`** : la méthode devient `trans()`. Le code
  qui comptait sur le cast `(string) $enum` cassera — il faut passer par
  `$enum->value` ou `$enum->trans()`.
- **Docblocks supprimés systématiquement**, y compris ceux des méthodes
  conservées.

## Licence

MIT — voir [LICENSE](LICENSE).

Copyright (c) 2024 Louise SOULIER.