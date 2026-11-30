### Formatter

We adhere to [PHPCS](https://github.com/PHPCSStandards/PHP_CodeSniffer) rules defined in the [phpcs.xml](https://github.com/wielebenwir/commonsbooking/blob/master/.phpcs.xml.dist) rules file, as  it is a mature tool and well established in the Wordpress-Plugin development scene.
A program to apply auto-formattable rules of PHPCS is `phpcbf` and we encourage everyone
to configure this tool in their IDE so that contribution commits consist of properly formatted code.
Both are already in the dev dependencies of the repository code.

We have an automatic check [as Github Action](https://github.com/wielebenwir/commonsbooking/tree/master/.github/workflows/phpcbf-check.yml) in our CI/CD-Pipeline, which prevents code contributions that not adhere to the rules.

#### Ignore formatter revisions

We use .git-blame-ignore-revs to track repo-wide cosmetic refactorings by auto format tools like prettier/phpcbf.
See [Github Documentation](https://docs.github.com/de/repositories/working-with-files/using-files/viewing-and-understanding-files#ignore-commits-in-the-blame-view)

You can also configure your local git so it always ignores the revs in that file:

```bash
git config blame.ignoreRevsFile .git-blame-ignore-revs
```

### Date and time handling

Status: **design proposal**, not implemented. Describes the current storage convention, its defects, the target
contract (UTC storage, WordPress timezone for all wall-clock semantics) and a phased migration path.

#### 1. Current state

##### 1.1 Storage convention ("local-as-UTC")

WordPress forces PHP's default timezone to `UTC`. CommonsBooking persists instants as Unix timestamps whose value is
the **local wall-clock time encoded as if it were UTC**. Example, WP timezone `Europe/Berlin`, booking starts
2026-07-01 10:00 local:

| Representation | Value | Meaning of value |
|---|---|---|
| Stored today | `1782900000` | 2026-07-01 10:00 **UTC** (wrong instant, correct wall-clock) |
| True instant | `1782892800` | 2026-07-01 08:00 UTC = 10:00 CEST |

This works internally because every writer and reader uses UTC-default `date()`/`strtotime()`, so offsets cancel
out. Day arithmetic is DST-free (every day is 86400 s). Affected persisted values:

| Data | Key | Written by | Convention |
|---|---|---|---|
| Timeframe / booking / restriction start | `repetition-start` | CMB2 `text_date_timestamp` / `text_datetime_timestamp`, `Wordpress\CustomPostType\Booking::handleFormRequest`, `Migration::migrateTimeframe/Booking` | local-as-UTC |
| Timeframe / booking / restriction end | `repetition-end` | same; `Timeframe::sanitizeRepetitionEndDate` adds 23:59:59 | local-as-UTC |
| Booking cancellation | `cancellation_time` | `current_time( 'timestamp' )` (`Model/Booking.php:112`, `Wordpress/CustomPostType/Booking.php:352`) | local-as-UTC |
| Restriction notification sent | `restriction-sent` | `time()` (`Wordpress/CustomPostType/Restriction.php:541`) | **true UTC** |
| Booking-code e-mail schedule | `NEXT_CRON_EMAIL`, `CRON_EMAIL_CODES['cron-email-booking-code-start']` | `Service/BookingCodes.php`, `View/BookingCodes.php` (CMB2 date + `DateTimeImmutable('@…')`) | local-as-UTC (date-at-midnight) |
| Export range options | `export-timerange-start/-end` | CMB2 `text_date_timestamp` | local-as-UTC |
| Times of day | `start-time`, `end-time`, reminder/export `text_time` options | CMB2 `text_time` | `H:i` wall-clock string |
| Calendar dates | `timeframe_manual_date`, booking codes `date`, holidays | strings | `Y-m-d` wall-clock date |

Slot timestamps sent to the frontend (`Model/Day::getSlotTimestampStart/End`) are generated as
`strtotime( 'Y-m-d' ) + n * 3600`, i.e. local-as-UTC, and posted back unchanged as `repetition-start/-end`.
The JS (`assets/public/js/src/litepicker.js`) treats them as opaque values; it does no date arithmetic on them.

##### 1.2 Defects caused by mixing conventions

Every place that mixes a true-UTC source (`time()`, `date()`, `strtotime( 'now'|'today'|'midnight' )`, `wp_date()`,
WP-Cron) with local-as-UTC data is off by the site's UTC offset. Identified candidates (to be confirmed with
timezone-parameterised tests, see §5):

| Location | Problem |
|---|---|
| `View/Calendar.php:421`, `API/AvailabilityRoute.php:48`, `API/GBFS/StationStatus.php:68-69`, `View/Item.php:74`, `View/Location.php:72`, `Repository/BookingCodes.php:70` | "today" computed in UTC via `date()`/`time()`; for UTC+n sites the calendar starts on the previous day between 00:00 and n:00 local |
| `Service/Booking.php:74,90,111` | reminder/feedback mail day boundaries use UTC midnight, compared against local-as-UTC meta |
| `Model/Timeframe.php:250` | `strtotime( 'now' )` (true UTC) compared with stored local-as-UTC start/end |
| `View/BookingCodes.php:37,313,333`, `Service/BookingCodes.php:78` | UTC `today`/`midnight` mixed with local-date timestamps |
| `View/BookingCodes.php:446`, `Messages/BookingCodesMessage.php:87-88`, `View/BookingCodes.php:222,361` | `wp_date()` (expects true UTC, applies offset) fed local-as-UTC values: double offset; UTC−n sites show the previous day |
| `View/Restriction.php:24`, `Wordpress/CustomPostType/Restriction.php:191` | `restriction-sent` is true UTC but rendered with `date()`: displays UTC wall-clock |
| `Service/Scheduler.php:59` | `strtotime( 'HH:MM' )` schedules WP-Cron at that time **UTC**, not site-local |
| `Service/Cache.php:270-271` | expiry "until tomorrow" computed from local `now` but via UTC `strtotime( 'tomorrow' )` — consistent only by accident |
| `Service/TimeframeExport.php:641,644` | `date( 'c', … )` on local-as-UTC emits `+00:00`: wrong instant in CSV export |
| `Model/Timeframe::getUTCStartDateDateTime/getUTCEndDateDateTime`, `Model/Booking` iCal path | full-day vs. partial-day branch converts only partial-day values; two conventions inside one accessor |
| `Helper/Helper::getLastFullDayTimestamp` | `ts - ts % 86400` is UTC midnight; correct only under local-as-UTC |
| `View/Calendar.php:213` | `get_date_from_gmt()` applied to a month string that was never GMT |
| `Model/Day::getTimeframeSlots` | assumes 24 one-hour slots; under true UTC a DST day has 23 or 25 local hours |
| Test suite | no test sets `timezone_string`; WP default is UTC where both conventions coincide, so none of the above is detectable |

##### 1.3 Helper sprawl

`Helper/Wordpress.php` exposes four overlapping converters with misleading names:
`getUTCDateTimeByTimestamp` (no conversion, labels value UTC), `convertTimestampToUTCDatetime` (legacy → true UTC),
`getUTCDateTime` (parse in UTC), `getLocalDateTime` (true UTC → local). `Helper/Helper.php` adds
`getLastFullHourTimestamp`, `getLastFullDayTimestamp`, `FormattedDate/Time` (via `date_i18n`, which expects
local-as-UTC input). Roughly 200 direct calls to `date()`, `strtotime()`, `mktime()`, `current_time( 'timestamp' )`,
`date_i18n()`, `wp_date()` exist in `src/` and `includes/` (inventory in §7).

#### 2. Target contract

1. **Instants are stored as true Unix timestamps (seconds since epoch, UTC).** Applies to `repetition-start`,
   `repetition-end`, `cancellation_time`, `restriction-sent`, `NEXT_CRON_EMAIL`, `cron-email-booking-code-start`,
   `export-timerange-start/-end`, and every future instant.
2. **Wall-clock semantics use `wp_timezone()` exclusively.** "Today", "midnight", day boundaries, slot grids,
   advance-booking windows, cron execution times, display formatting.
3. **Non-instants stay wall-clock strings.** `Y-m-d` dates (manual dates, holidays, booking-code dates, `Day` keys)
   and `H:i` times of day (`start-time`, `end-time`, cron times) are interpreted in `wp_timezone()` at use time.
   They are recurrence rules, not instants, and must not be converted.
4. **Full-day boundaries**: `repetition-start` = local 00:00:00 of the start date, `repetition-end` = local 23:59:59
   of the end date, each converted to UTC at write time. (Half-open `[start, next-day 00:00)` intervals would remove
   the −1 s convention; out of scope, see §8.)
5. **In code, only `DateTimeImmutable` with an explicit zone.** No `date()`, `strtotime()`, `mktime()`,
   `current_time( 'timestamp' )`, `date_i18n()` with a timestamp, or `DateTime` (mutable) in `src/`. Formatting via
   `wp_date()`; `gmdate()` only for protocol output that is explicitly UTC.
6. **One conversion point.** All reads/writes of instant meta pass through the helper in §3; models never call
   `get_post_meta()` for instant keys directly.

#### 3. Helper API

New `CommonsBooking\Helper\Time` (final, static facade) backed by an injectable clock.

```php
namespace CommonsBooking\Helper;

interface Clock { public function now(): \DateTimeImmutable; }           // UTC instant
final class SystemClock implements Clock { /* new DateTimeImmutable('now', UTC) */ }
final class FrozenClock implements Clock { /* tests */ }

final class Time {
    public static function setClock( Clock $clock ): void;
    public static function tz(): \DateTimeZone;                         // wp_timezone(), memoised; reset on
                                                                       // update_option_timezone_string / _gmt_offset
    public static function now(): \DateTimeImmutable;                   // in tz()
    public static function today(): \DateTimeImmutable;                 // local 00:00:00
    public static function fromTimestamp( int $ts ): \DateTimeImmutable; // true UTC ts -> tz()
    public static function fromLocal( string $wallclock ): \DateTimeImmutable; // parse in tz(), throws on invalid
    public static function startOfDay( \DateTimeInterface|string $d ): \DateTimeImmutable;
    public static function endOfDay( \DateTimeInterface|string $d ): \DateTimeImmutable;   // 23:59:59
    public static function addDays( \DateTimeImmutable $d, int $n ): \DateTimeImmutable;   // wall-clock, DST-safe
    public static function dateKey( \DateTimeInterface $d ): string;    // 'Y-m-d' in tz()
    public static function atTimeOfDay( string $date, string $hhmm ): \DateTimeImmutable;
    /** @return array<array{0:\DateTimeImmutable,1:\DateTimeImmutable}> wall-clock slots, 23/25 on DST days */
    public static function daySlots( string $date, int $minutes ): array;
    public static function format( \DateTimeInterface|int $d, string $format ): string; // wp_date()

    // persistence boundary – the only place that knows the storage format
    public static function toStorage( \DateTimeInterface $d ): int;
    public static function fromStorage( $meta, ?int $postId = null ): ?\DateTimeImmutable;

    // transition only (removed after phase 4)
    public static function legacyToUtc( int $legacy, bool $isEndBoundary = false ): int;
    public static function utcToLegacy( int $utc ): int;
}
```

`toStorage()`/`fromStorage()` read a storage-mode switch (§4.3). During phases 1–3 they implement local-as-UTC, so all
call sites can be migrated without behaviour change; phase 4 flips the switch.

Deprecate and later remove: `Wordpress::getUTCDateTimeByTimestamp`, `::convertTimestampToUTCDatetime`,
`::getUTCDateTime`, `::getLocalDateTime`, `Helper::getLastFullHourTimestamp`, `::getLastFullDayTimestamp`,
`::FormattedDate/Time/DateTime` (become thin wrappers over `Time::format`), and the duplicated
`get*DateDateTime`/`getUTC*DateDateTime` pairs in `Model/Timeframe`, `Model/Booking`, `Model/Restriction`
(collapse into `getStart(): ?DateTimeImmutable` / `getEnd(): ?DateTimeImmutable`).

#### 4. Storage migration

##### 4.1 Persistence boundaries to change

| Boundary | Change |
|---|---|
| CMB2 `text_date_timestamp` / `text_datetime_timestamp` fields (`Wordpress/CustomPostType/Timeframe.php:681,711`, `Restriction.php:454,464`, `Booking.php:782,799`, `includes/OptionsArray.php:1356,1366`) | Keep field types (meta must stay numeric for SQL). Add `escape_cb` (stored → local wall-clock for the input) and `sanitization_cb` (posted local date/time → `Time::toStorage`). CMB2's `text_datetime_timestamp_timezone` is unsuitable: it stores a serialized object. |
| `Timeframe::sanitizeRepetitionEndDate` | `Time::endOfDay()` instead of `strtotime( '+23 Hours +59 Minutes +59 Seconds' )` |
| Frontend booking (`Model/Day::getSlotTimestampStart/End`, `Wordpress/CustomPostType/Booking::handleFormRequest`) | Slots from `Time::daySlots()`; emitted and accepted values are true UTC; validate posted values fall on a slot boundary |
| Admin list filters (`Wordpress/CustomPostType/Timeframe.php:394,406`, booking list) | `Time::startOfDay( $_GET[…] )->getTimestamp()` |
| Raw SQL bounds (`Repository/Timeframe.php` `getFilterByDateQuery`, `getFilterFromDateQuery`, `getTimerangeQuery`; `Repository/Booking.php` meta queries; `Repository/Restriction.php:172`) | Bounds via `Time::startOfDay/endOfDay`. Local→UTC is monotonic (except DST folds, §4.2), so `<=`/`>=` semantics are preserved. Remove hard-coded `3000000000` upper bound in favour of `PHP_INT_MAX`-safe open-end handling. |
| WP-Cron (`Service/Scheduler.php:59`) | `Time::atTimeOfDay( today, $executionTime )->getTimestamp()`; reschedule all jobs on upgrade and on timezone option change |
| Cancellation / sent timestamps | `Time::toStorage( Time::now() )` |
| Outbound: iCal (`Service/iCalendar.php`) | Partial-day events from instants with TZID; full-day events from `dateKey()`; drop the full-day/partial-day conversion branch |
| Outbound: CSV export (`Service/TimeframeExport.php:641,644`) | `wp_date( 'c', $ts )` – correct offset |
| Outbound: REST/GBFS | already ISO-8601 UTC where `date( 'c' )` is applied to `time()`; switch to `gmdate( 'c' )` to make intent explicit |

##### 4.2 Conversion algorithm

```php
public static function legacyToUtc( int $legacy, bool $isEndBoundary = false ): int {
    $wall = gmdate( 'Y-m-d H:i:s', $legacy );          // the wall-clock the user entered
    $dt   = new DateTimeImmutable( $wall, self::tz() );
    $ts   = $dt->getTimestamp();
    // DST fold (e.g. 02:30 on the autumn change exists twice): PHP picks the first (earlier) instant.
    // End boundaries take the later instant so intervals never shrink.
    if ( $isEndBoundary ) {
        $later = $ts + 3600;                              // generalise: use tz()->getTransitions()
        if ( gmdate( 'Y-m-d H:i:s', $later + self::tz()->getOffset( new DateTimeImmutable( "@$later" ) ) ) === $wall ) {
            $ts = $later;
        }
    }
    // DST gap (02:30 on the spring change does not exist): PHP moves forward by the gap length.
    // Acceptable: such values only arise from hourly slots inside the gap, which daySlots() no longer produces.
    return $ts;
}
```

Sites whose `wp_timezone()` offset is `+00:00` for the whole data range are a no-op (fast path: skip the batch).
Offset-only zones (`gmt_offset` without `timezone_string`, e.g. `+05:30`) have no transitions; conversion is a
constant shift.

##### 4.3 Execution

- **State**: option `commonsbooking_datetime_storage` ∈ `legacy | migrating | utc`. Missing = `legacy` on existing
  installs. Fresh installs set `utc` on activation (AJAX upgrade tasks are skipped on new installs, see
  `Upgrade::$ajaxUpgradeTasks`).
- **Per-post marker** `_cb_datetime_storage = 'utc'` set atomically with the converted values.
  `Time::fromStorage( $meta, $postId )` uses the marker while state is `migrating`, so the site stays usable;
  writes always produce UTC + marker once state ≠ `legacy`.
- **Batching**: register as an AJAX upgrade task (`Upgrade::$ajaxUpgradeTasks`, existing page/done protocol),
  200 posts per batch across `cb_timeframe`, `cb_booking`, `cb_restriction`, then options and booking-code meta.
  `restriction-sent` is already true UTC: **do not convert**.
- **Backup**: copy each original value to `_cb_legacy_<key>` before overwrite. Provide a WP-CLI command
  `wp commonsbooking datetime rollback` that restores from backups and resets the state option. Delete backups in a
  later release.
- **Post-migration**: clear plugin cache, reschedule cron jobs, set state `utc`.
- **Timezone changes after migration**: instants stay fixed, so wall-clock of existing data shifts — correct for
  bookings, wrong for full-day timeframes/restrictions, which are semantically dates. Hook
  `update_option_timezone_string` / `update_option_gmt_offset`: show an admin notice and offer a task that re-anchors
  full-day `repetition-start/-end` to the new zone (convert old-tz wall-clock date → new-tz boundaries).
- **Versioning**: breaking for anything reading meta directly (themes, snippets, external API consumers of raw meta).
  Ship as a minor-major bump with changelog entry and a `commonsbooking_datetime_storage` constant/filter that
  integrators can check.

#### 5. Test strategy

- `BaseTestCase::withTimezone( string $tz )` sets `timezone_string`/`gmt_offset` and resets `Time::tz()`;
  `Time::setClock( new FrozenClock(…) )` replaces all `strtotime( 'now' )`-style test fixtures.
- Run date-sensitive suites (Model\Day, Calendar, Timeframe, Booking, Restriction, Repository\*, Service\Booking,
  BookingCodes, iCalendar, TimeframeExport, Scheduler) via data provider over:
  `UTC`, `Europe/Berlin`, `America/New_York`, `Pacific/Kiritimati` (+14), `Pacific/Pago_Pago` (−11),
  `Australia/Lord_Howe` (30-min DST), offset-only `+05:30`.
- Fixed DST cases: 2026-03-29 and 2026-10-25 (EU), 2026-03-08 and 2026-11-01 (US); bookings spanning the change,
  hourly slots inside gap/fold, full-day timeframe ending on the change day.
- Frozen clock just before/after local midnight to catch UTC-"today" regressions (§1.2).
- Migration: `utcToLegacy( legacyToUtc( x ) ) === x` for all non-gap values; batch resume after interruption;
  rollback restores byte-identical meta.
- Lint: promote `WordPress.DateTime.RestrictedFunctions` and `WordPress.DateTime.CurrentTimeTimestamp` to errors in
  `.phpcs.xml.dist` (excluding `src/Helper/Time.php`); optionally `spaze/phpstan-disallowed-calls` for `strtotime`,
  `mktime`, `date_i18n`, `new DateTime`.

#### 6. Phases

Each phase is a separate PR, mergeable on its own.

| # | Scope | Behaviour change |
|---|---|---|
| 1 | `Time`, `Clock`, timezone test harness; tests characterising current behaviour in non-UTC zones | none |
| 2 | Fix §1.2 defects that exist under the current convention (UTC "today", `wp_date` double offset, `restriction-sent` display, cron time, CSV offset) | bug fixes only |
| 3 | Route all call sites (§7) through `Time`; collapse duplicate accessors; deprecate old helpers; storage still `legacy` | none |
| 4 | CMB2 callbacks, slot generation, SQL bounds via `toStorage`; migration task, marker, backup, rollback CLI, timezone-change hook; flip new installs to `utc` | storage format |
| 5 | Lint enforcement; remove deprecated helpers and legacy bridge after one release cycle | none |

#### 7. Call-site inventory

Direct date/time primitives per file at the time of writing (`date`, `strtotime`, `mktime`, `current_time`, `wp_date`,
`date_i18n`, `DateTimeZone`, `wp_timezone*`, `Wordpress::get*DateTime*`):

| Count | File | Count | File |
|---|---|---|---|
| 27 | `src/Model/Timeframe.php` | 3 | `src/Service/Booking.php` |
| 18 | `src/Model/Day.php` | 3 | `src/Service/BookingCodes.php` |
| 16 | `src/View/Calendar.php` | 3 | `src/Map/MapData.php` |
| 14 | `src/View/BookingCodes.php` | 3 | `src/Wordpress/CustomPostType/Restriction.php` |
| 14 | `src/Model/Booking.php` | 2 | `src/Wordpress/CustomPostType/Booking.php` |
| 9 | `src/Helper/Wordpress.php` | 2 | `src/View/Item.php`, `src/View/Dashboard.php` |
| 8 | `src/Repository/BookingCodes.php` | 2 | `src/Service/Scheduler.php`, `src/Service/Cache.php` |
| 7 | `src/Service/TimeframeExport.php` | 2 | `src/Service/BookingRule.php` |
| 7 | `src/Repository/Timeframe.php` | 2 | `src/Repository/Restriction.php`, `src/Repository/Booking.php` |
| 6 | `src/View/Booking.php` | 2 | `src/Model/Map.php`, `src/Messages/BookingCodesMessage.php` |
| 6 | `src/Model/Week.php` | 2 | `src/API/GBFS/SystemInformation.php`, `src/API/AvailabilityRoute.php` |
| 6 | `src/API/GBFS/StationStatus.php` | 1 | `src/View/View.php`, `src/View/Restriction.php`, `src/Service/Holiday.php` |
| 5 | `src/Wordpress/CustomPostType/Timeframe.php` | 1 | `src/API/GBFS/Discovery.php`, `src/API/GBFS/BaseRoute.php` |
| 5 | `src/Model/Calendar.php` | 1 | `includes/OptionsArray.php` |
| 4 | `src/Migration/Migration.php`, `src/Helper/Helper.php` | 3 | `src/View/Location.php`, `src/Service/iCalendar.php` |

Regenerate with:

```bash
grep -rnE "current_time|strtotime|\bdate\(|mktime|wp_date|date_i18n|DateTimeZone|wp_timezone|get(UTC|Local)DateTime|convertTimestampToUTCDatetime" src includes --include=*.php
```

#### 8. Open questions

1. Half-open intervals (`end` = next start, exclusive) instead of `23:59:59` / `hh:59:59` ends. Removes the `+60`/`+1`
   corrections in `Model/Booking.php:500,518` and `Repository/Timeframe.php:805`. Recommended, but a second data
   change; decide before phase 4 to migrate once.
2. Should full-day timeframes/restrictions store `Y-m-d` dates instead of instants? Semantically correct and immune
   to timezone changes, but breaks the numeric SQL range queries. Current recommendation: keep instants plus the
   re-anchor task (§4.3).
3. Do external integrations (CommonsAPI consumers, map plugins, site snippets) read `repetition-start/-end` directly?
   Determines how loud the deprecation notice must be and whether a compatibility filter returning legacy values is
   needed for one release.
4. Multi-site: `wp_timezone()` is per site; migration must run per blog.
