# Upgrading custom modules from webtrees 2.2 to 2.3

webtrees 2.3 replaces several libraries and reorganizes the HTTP layer. Most custom modules
written for 2.2 need changes before they run on 2.3. This guide lists what to check.

## Before you start

**A 2.2 module can take down the whole site on 2.3.** webtrees loads every `module.php` on every
request. Some incompatibilities, such as a typed property that no longer matches its parent class,
are fatal errors that webtrees cannot catch. Handle both versions explicitly.

### Release a separate version for 2.3

Give the 2.3 version a new major version number and declare the supported webtrees versions in
`composer.json`, so tools that read it offer the right version:

```json
"conflict": {
    "fisharebest/webtrees": "<2.3.0-dev"
}
```

The last version for 2.2 uses `"<2.2 || >=2.3.0-dev"`.

### Stay switched off on the wrong webtrees version

In `module.php`, before any of your own classes are loaded, return `null` on an unsupported
version. webtrees then skips the module. For example, in the version for 2.2:

```php
use Fisharebest\Webtrees\Webtrees;

if (version_compare(Webtrees::VERSION, '2.3.0-dev', '>=')) {
    return null;
}
```

You can also tell administrators with `FlashMessages::addMessage()`. Modules load before webtrees
sets up translations, so don't call `I18N` there; read the language from `Session::get('language')`.

## Libraries

| 2.2 | 2.3 |
| - | - |
| `illuminate/database` | `fisharebest/database` (see [Database](#database)) |
| `illuminate/support` (`Illuminate\Support\Collection`) | `fisharebest/collection` (`Fisharebest\Collection\Collection`) |
| `aura/router` | webtrees' own router in `app/Http/Routing` |
| `guzzlehttp/guzzle` | PSR-18: `Registry::container()->get(ClientInterface::class)` and `RequestFactoryInterface` |
| `intervention/image` | removed: use GD, or webtrees' own image services |
| `fig/http-message-util` (`StatusCodeInterface`) | `Enums\HttpStatusCode` |
| `fisharebest/localization` | `I18N\Languages\*` and `Factories\LanguageFactory` |

`Fisharebest\Collection\Collection` has fewer methods than the Laravel one. Use `array()` instead
of `all()` or `toArray()`. Check every method you call.

## Database

`DB::table()` now defines a table schema; it no longer starts a query.

| 2.2 | 2.3 |
| - | - |
| `DB::table('user')` | `DB::query()->from('user')` |
| `->where('a', '=', $b)`, `->where('a', $b)` | `->whereEqual('a', $b)` |
| `->where('a', 'LIKE', $b)` | `->whereLike('a', $b)` |
| `->whereIn('a', $list)` | `->whereIn('a', $list)` |
| `->where(function ($q) { … })` | `->whereNested(static fn (QueryBuilder $query): QueryBuilder => …)` |
| `->orderBy('a')`, `->orderByDesc('a')` | `->orderBy(DB::ascending('a'))`, `->orderBy(DB::descending('a'))` |
| `->join('b', 'b.x', '=', 'a.y')` | `->join('b', ['b.x' => 'a.y'])` |
| `->get()`, `->first()` without `select()` | add `->select('*')` or the columns you need |
| `->get()` returns a Collection | returns an array |
| `Illuminate\Database\QueryException` | `Fisharebest\Database\Exceptions\QueryException` |

- The query builder is immutable. Assign the result when you add clauses conditionally.
- The `migrations` folder and `MigrationService` are gone. To create a table, define it with
  `DB::table()`, `DB::integer()`, `DB::varchar()` and so on. Then run the statements from
  `DB::connection()->adaptor()->createTableSQL($table->withPrefix(DB::connection()->prefix()))`.
  Check `DB::hasTable()` first. A table that a module created on 2.2 stays as it is.
- `DB::iLike()`, `DB::lastInsertId()`, `DB::binaryColumn()`, `DB::collation()` and
  `DB::regexOperator()` are gone.

## HTTP layer and routes

- Most request handlers moved from `Http\RequestHandlers` to `Http\Controllers`. A page and its
  form handler are often one controller with `get()` and `post()` methods. Examples:
  `AccountEdit` and `AccountUpdate` became `Account`; `ModulesAllPage` became `ModulesAll`.
- A controller's methods take resolved route parameters, e.g.
  `AddNewFact::get(ServerRequestInterface $request, Tree $tree)`.
- `route('module', […])` no longer exists. Use `route(ModuleAction::class, […])` with
  `Http\RequestHandlers\ModuleAction`. Route names are controller class names.
- `response()` and `redirect()` take an `HttpStatusCode` case, not an integer.
- `HttpAccessDeniedException` became `HttpForbiddenException`.
  `HttpServerErrorException` became `HttpInternalServerErrorException`.
- `data/config.ini.php` must define `base_url`. Test environments that write their own config
  need it too.

## Enums instead of constants

| 2.2 | 2.3 |
| - | - |
| `Auth::PRIV_PRIVATE`, `PRIV_USER`, `PRIV_NONE`, `PRIV_HIDE` | `AccessLevel::Public`, `Member`, `Manager`, `Hidden` |
| `protected int $access_level = Auth::PRIV_USER;` | `protected AccessLevel $access_level = AccessLevel::Member;` |
| `accessLevel(…): int` | `accessLevel(…): AccessLevel` |
| `'LOCKED'`, `'PRIVACY'`, … (RESN values) | `Restriction::Locked->value`, … |
| `StatusCodeInterface::STATUS_OK` | `HttpStatusCode::OK` |

The typed `$access_level` property is the fatal error mentioned above: a module that still
declares it as `int` stops every page of the site.

## Translations and languages

| 2.2 | 2.3 |
| - | - |
| `I18N::PLURAL`, `I18N::CONTEXT` | `I18N\Translation::PLURAL_SEPARATOR`, `CONTEXT_SEPARATOR` |
| `I18N::comparator()($a, $b)` | `I18N::compare($a, $b)` |
| `I18N::activeLocales()` | `I18N::activeLanguages()` (language tag => endonym) |
| `I18N::locale()` | `I18N::languageTag()`, or `LanguageFactory` for the language object |
| `I18N::direction()`, `I18N::scriptDirection()` | `I18N::textDirection()` (`Enums\TextDirection`) |

If `customTranslations()` throws, for example because a language file uses `I18N::PLURAL`,
webtrees drops the translations of all custom modules without an error message.

## Dates and times

- `Registry::timeFactory()`, `TimeFactory` and `Timestamp` are gone.
  `Registry::timestampFactory()->now()` returns a `CarbonImmutable`.
  `todayJulianDay()` gives today's Julian day.
- `Individual::birthDateComparator()` and `deathDateComparator()` became
  `IndividualComparator::byBirthDate` and `byDeathDate`. `GedcomRecord::nameComparator()` and
  `lastChangeComparator()` became `GedcomRecordComparator::byName` and `byLastChange`.

## Other changes

- `Validator::array()` accepts only arrays of strings. Use `arrayArray()` for nested arrays and
  `list()` for lists.
- `random_string()` is a new helper function for tokens.
- The `CalendarMenuModule`, `CkeditorModule` and `SiteMapModule` modules were removed.
- `Tree::getFactPrivacy()`, `getIndividualFactPrivacy()` and `getIndividualPrivacy()` are gone.
  See `Tree::canShowRecord()` and `Tree::canShowTag()`.
- Views changed in many places. If your module calls or overrides core views, compare them with
  `resources/views`. For example, date inputs now use `data-wt-reformat-date-order`.

## Checking your module

- Run PHPStan on your module with webtrees 2.3 in `scanDirectories`. It finds most missing
  classes, methods and constants.
- Load every page of your module with the PHP error log open. Some errors, such as failed
  translations, only show up there or not at all.
