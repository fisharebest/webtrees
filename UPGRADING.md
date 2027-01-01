# Upgrading custom modules from webtrees 2.2 to 2.3

webtrees 2.3 replaces several libraries and reorganizes the HTTP layer. Most custom modules
written for 2.2 need changes before they run on 2.3. This guide lists what to check.
[Step by step](#step-by-step) at the end puts it in an order you can work through.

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

The version for 2.3 does the same with `'<'`. You can also tell administrators with `FlashMessages::addMessage()`. Modules load before webtrees
sets up translations, so don't call `I18N` there; read the language from `Session::get('language')`.

### Keep 2.2 sites from seeing the 2.3 version as an update

- If `customModuleLatestVersionUrl()` reads a file such as `latest-version.txt`, keep that file
  on the last 2.2 version. Let the 2.3 version read a separate file, for example
  `latest-version-2.3.txt`.
- If your module asks GitHub for `releases/latest`, a 2.3 release becomes "latest" for 2.2
  sites too. Filter the releases by the webtrees version.
- Tools that list module versions can read the `conflict` rule from the `composer.json` of each
  release. Set it in both lines.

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
of `all()` or `toArray()`. There is no `each()`, `sortBy()`, `groupBy()` or `flatMap()`, and the
`collect()` and `head()` helpers are gone. Use `foreach`, `usort()` and arrays instead.
Check every method you call.

Guzzle options have Symfony HttpClient equivalents if you build your own client:
`new Psr18Client(HttpClient::create(['timeout' => …, 'max_duration' => …, 'max_redirects' => …]))`.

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
| `->get()`, `->first()`, `->exists()` without `select()` | add `->select()` with the columns you need |
| `->skip($n)->take($m)` | `->skip($n)->take($m)` or `->offset($n)->limit($m)` |
| `->updateOrInsert($keys, $values)` | `->insertOrUpdate($keys, $insert, $update)`; needs a unique key on `$keys` |
| `->get()` returns a Collection | returns an array |
| `Illuminate\Database\QueryException` | `Fisharebest\Database\Exceptions\QueryException` |

- The query builder is immutable. Assign the result when you add clauses conditionally:
  `$query = $query->whereEqual(…)`. A call without assignment is silently lost.
- `chunkById()` is gone. Select the rows and loop over them.
- `delete()` on a query with a join is not supported. Select the ids first, then delete with
  `whereIn()`.
- The `migrations` folder and `MigrationService` are gone. To create a table, define it with
  `DB::table()`, `DB::integer()`, `DB::varchar()` and so on. Then run the statements from
  `DB::connection()->adaptor()->createTableSQL($table->withPrefix(DB::connection()->prefix()))`.
  Check `DB::hasTable()` first. A table that a module created on 2.2 stays as it is.
- `DB::iLike()`, `DB::lastInsertId()`, `DB::binaryColumn()`, `DB::collation()` and
  `DB::regexOperator()` are gone.

## HTTP layer and routes

### Routes of your own

2.2 code like

```php
Registry::routeFactory()->routeMap()
    ->get(MyPage::class, '/tree/{tree}/my-page', MyPage::class)
    ->allows(RequestMethodInterface::METHOD_POST);
```

becomes

```php
Registry::container()->set(MyPage::class, new MyPage($this));
Registry::routeFactory()->routeMap()->add('/tree/{tree}/my-page', MyPage::class, [MyMiddleware::class]);
```

- webtrees takes the controller from the container. Register your instance with
  `Registry::container()->set()` if its constructor needs arguments such as the module.
  If the module itself handles the route, register `$this`.
- The route name is the controller class: `route(MyPage::class, ['tree' => $tree->name()])`.
  Parameters that are not in the URL become the query string.
- A controller that implements `RequestHandlerInterface` gets `handle()`. Otherwise webtrees calls
  `get()` or `post()` with resolved parameters.
- Route parameters and `tree` are request attributes, as before. The `route` attribute is now a
  `Http\Routing\Route` with the readonly properties `controller` and `url`.
- A module that implements `MiddlewareInterface` still runs on every request.

### Other changes

- Most request handlers moved from `Http\RequestHandlers` to `Http\Controllers`. A page and its
  form handler are often one controller with `get()` and `post()` methods. Examples:
  `AccountEdit` and `AccountUpdate` became `Account`; `ModulesAllPage` became `ModulesAll`.
- A controller's methods take resolved route parameters, e.g.
  `AddNewFact::get(ServerRequestInterface $request, Tree $tree)`.
- `route('module', […])` no longer exists. Use `route(ModuleAction::class, […])` with
  `Http\RequestHandlers\ModuleAction`. Route names are controller class names.
- `response()` and `redirect()` take an `HttpStatusCode` case, not an integer.
  `HttpRequestMethod::POST` and `::GET` replace `RequestMethodInterface::METHOD_POST` and `METHOD_GET`.
- `viewResponse()` no longer passes your view data to the layout. The layout gets only
  `content`, `title`, `meta_description`, `meta_robots`, `modules`, `request`, `theme` and `tree`.
  Push styles and scripts from your own view with `View::push('styles')` and `View::push('javascript')`.
  A custom layout that reads other variables fails with "undefined variable".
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

| `$individual->sex() === 'M'` | `$individual->sex() === Sex::Male`, or `->sex()->value` for the letter |
| `$date->qual1`, `$date->qual2` | `$date->type` (`Enums\DateType`, e.g. `DateType::Exact`) |

The typed `$access_level` property is the fatal error mentioned above: a module that still
declares it as `int` stops every page of the site.

`sex()` returning an enum breaks quietly: string comparisons are just false, and passing it
where a string is expected fails only at runtime.

## Translations and languages

| 2.2 | 2.3 |
| - | - |
| `I18N::PLURAL`, `I18N::CONTEXT` | `I18N\Translation::PLURAL_SEPARATOR`, `CONTEXT_SEPARATOR` |
| `I18N::comparator()($a, $b)` | `I18N::compare($a, $b)` |
| `I18N::activeLocales()` | `I18N::activeLanguages()` (language tag => endonym) |
| `I18N::locale()` | `I18N::languageTag()`, or `LanguageFactory` for the language object |
| `I18N::direction()`, `I18N::scriptDirection()` | `I18N::textDirection()` (`Enums\TextDirection`) |

Translations from a `.mo` file:
`I18N\Translation::fromMoStream(fopen($file, 'rb'))->toArray()`.
`(new LanguageFactory())->fromLanguageTag($tag)` gives the language object, e.g. for
`pluralRule()`. It returns US English for unknown tags.

If `customTranslations()` throws, for example because a language file uses `I18N::PLURAL`,
webtrees drops the translations of all custom modules without an error message.

## Dates and times

- `Registry::timeFactory()`, `TimeFactory` and `Timestamp` are gone.
  `Registry::timestampFactory()->now()` returns a `CarbonImmutable`.
  `todayJulianDay()` gives today's Julian day. `CarbonImmutable` has no `julianDay()`.
- `Date::display()` ignores its format argument, and `AbstractCalendarDate::format()` is gone.
  Build the text from `day()`, `month()`, `year()` and `gedcomMonth()`, or let webtrees display
  a partial date, e.g. `(new Date('12 MAY'))->display()`.
- `Individual::birthDateComparator()` and `deathDateComparator()` became
  `IndividualComparator::byBirthDate` and `byDeathDate`. `GedcomRecord::nameComparator()` and
  `lastChangeComparator()` became `GedcomRecordComparator::byName` and `byLastChange`.

## Other changes

- `Validator::array()` accepts only arrays of strings. Use `arrayArray()` for nested arrays and
  `list()` for lists.
- `random_string()` is a new helper function for tokens.
- The `CalendarMenuModule`, `CkeditorModule` and `SiteMapModule` modules were removed.
- `Tree::getFactPrivacy()`, `getIndividualFactPrivacy()` and `getIndividualPrivacy()` are gone.
  Use `Tree::canShowRecord($xref, $access_level)`, which returns `null` if no rule applies, and
  `Tree::canShowTag($tag, $access_level)`.
- Views changed in many places. If your module calls or overrides core views, compare them with
  `resources/views`. For example, date inputs now use `data-wt-reformat-date-order`.

## Checking your module

- Run PHPStan with webtrees 2.3 in `scanDirectories`, at level 5 or higher. Lower levels miss
  wrong argument types such as the `Sex` enum. Run it once more with webtrees 2.2 and compare:
  only the new errors come from 2.3.
- PHPStan does not read views. Search them, and the rest of your code, for removed names:
  `Illuminate`, `Aura\Router`, `GuzzleHttp`, `Fig\Http`, `Fisharebest\Localization`,
  `Intervention\Image`, `RequestHandlers\`, `route('module'`, `->sex()`, `Auth::PRIV_`,
  `I18N::PLURAL`, `I18N::direction`, `I18N::locale`, `I18N::comparator`, `->qual1`.
- Load every page and action of your module on a 2.3 installation, as administrator and as
  visitor. Then read the errors in the webtrees log (Control panel → Website logs, type "error")
  and in the PHP error log. Some errors, such as failed translations, only show up there.
- Install the 2.3 version on a 2.2 installation. It should stay switched off, and all pages
  should still load.

## Step by step

1. Release a last 2.2 version that switches itself off on 2.3, with the `conflict` rule
   for 2.2 ([Before you start](#before-you-start)).
2. Create a branch for 2.3. Raise the major version, set the `conflict` rule for 2.3 and the
   version check in `module.php`. Point the update check of the 2.3 line to its own file.
3. Run PHPStan against 2.2 and 2.3 and save both results ([Checking your module](#checking-your-module)).
4. Replace removed libraries: `Illuminate`, Guzzle, Aura, `Fig`, `Fisharebest\Localization`
   ([Libraries](#libraries)).
5. Port the database queries and table creation ([Database](#database)).
6. Port the routes and renamed controllers ([HTTP layer and routes](#http-layer-and-routes)).
7. Replace constants with enums, including `sex()` and date qualifiers ([Enums](#enums-instead-of-constants)).
8. Fix translations, language files and dates ([Translations](#translations-and-languages),
   [Dates and times](#dates-and-times)).
9. Search views and code for removed names, then run PHPStan again until no new errors remain.
10. Test on 2.3 with the logs open, then test the switch-off on 2.2.
11. Update the README: which version for which webtrees, and how to update from 2.2.
12. Merge and release the 2.3 version only after webtrees 2.3 is released. Until then, 2.2 sites
    may be offered it as an update.
