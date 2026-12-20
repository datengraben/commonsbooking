# Benchmarks

Measure, store and compare performance with one command. Everything is PHP and reuses
[phpbench](https://phpbench.readthedocs.io/) (runner, statistics, environment info, its own run storage).

| Command | What it does |
|---|---|
| `composer bench` | Runs the phpbench suite, appends the results to `build/benchmark/results.jsonl`, prints the analysis |
| `composer bench:analyze` | Recorded runs, latest results, cache-mode matrix, comparison with the previous run |
| `composer bench:http -- --url=...` | Response times (time to first byte) of pages of any running site |
| `php bin/bench.php import FILE.xml` | Imports a phpbench XML dump, e.g. from a CI run |
| `php bin/bench.php help` | All options |

Pass options after `--`, e.g. `composer bench -- --label=before --size=medium`.

## Setup (once)

The suite runs inside the WordPress PHPUnit test library, like the PHPUnit tests:

```bash
composer install
bash bin/install-wp-tests.sh wordpress_test root root localhost latest
# optional, if the test library is not in /tmp/wordpress-tests-lib:
export WP_TESTS_DIR=/path/to/wordpress-tests-lib
```

## Compare two code states

```bash
git checkout master
composer bench -- --label=before
git checkout my-branch
composer bench -- --label=after
composer bench:analyze -- --baseline=before --candidate=after
```

Selectors (`--run`, `--baseline`, `--candidate`) match a run id prefix, a label, a git sha (7+ characters) or a branch.
If a selector matches several runs, their samples are pooled. Without `--baseline`, the previous run of the same
machine and source is used. A change counts as real only if it exceeds both 5 % and twice the relative standard
deviation of either side; everything else is reported as `noise`.

## What is measured

Every subject runs in three variants (phpbench parameter `cache`):

| Mode | Meaning |
|---|---|
| `disabled` | plugin cache off, everything is computed |
| `cold` | plugin cache on but empty: the first request after a full cache clear (upper bound; a booking only clears part of the cache) |
| `warm` | plugin cache on and filled by one call of the same subject (once per variant) |

Before each measured call, the WordPress runtime object cache is flushed, so every measurement behaves like a fresh request.
The plugin cache uses a filesystem adapter in `build/benchmark/cache`.

Fixture size: `--size=small|medium|large` (or `CB_BENCH_SIZE`). `large` is the former `CalendarBench` fixture
(100 items with one booking per day over 110 days, plus items and locations without timeframe).
Bookings are created relative to the current date.

| Subject | Code path |
|---|---|
| `CalendarBench::benchRenderTable` | `[cb_items_table]`, all items x locations x days |
| `CalendarBench::benchItemCalendar` | calendar data of one item page, 60 days |
| `BookingListBench::benchBookingList` | booking list of an administrator |

## Page timings of a real site

No test environment needed, only PHP with curl. Useful to compare cache settings on a large instance:

```bash
# CommonsBooking settings > Advanced Options > Advanced caching settings > Cache Adapter: Disabled
composer bench:http -- --label=site-cache-disabled --requests=20 --url=https://example.org/items/ --url=https://example.org/item/bike/
# set the cache adapter back to Filesystem (or Redis), then
composer bench:http -- --label=site-cache-on --requests=20 --url=https://example.org/items/ --url=https://example.org/item/bike/
composer bench:analyze -- --baseline=site-cache-disabled --candidate=site-cache-on
```

- Requests are sequential over one connection: samples are server time, not TLS handshakes. One warmup request per URL is not recorded (`--warmup=N`).
- `--bust` adds a random query argument to bypass page caches and CDNs.
- `--header="Cookie: ..."` measures logged-in pages.
- Host names are stored as a hash unless `--keep-host` is given. With `WP_DEBUG` enabled, the plugin cache is always off.

## Results

- `build/benchmark/results.jsonl` (git-ignored): one JSON object per run and variant, with label, git branch/sha/dirty,
  anonymous machine id, PHP version, phpbench machine baselines (`env.sampler`), all samples in microseconds and their statistics.
  Change the file with `--results=FILE` or `CB_BENCH_RESULTS`.
- Sharing: commit a JSONL file to `tests/benchmark/results/<topic>.jsonl`. `bench:analyze` reads it together with your local file.
  Comparisons only use results of the same machine (override with `--any-machine`).
- phpbench keeps its own copy of every run in `build/benchmark/phpbench-storage`, tagged with the label:
  `vendor/bin/phpbench log`, `vendor/bin/phpbench report --ref=before --report=aggregate`, or compare while running with
  `composer bench -- --label=after -- --ref=before`.

## Add a benchmark

Create `tests/benchmark/<Area>/<Name>Bench.php`:

```php
/**
 * @ParamProviders({"provideCacheModes"})
 */
class ItemListBench {
	public function provideCacheModes(): array {
		return BenchFixture::cacheModeParams();
	}

	/**
	 * @BeforeMethods({"setUpItemList"})
	 */
	public function benchItemList( array $params ): void {
		\CommonsBooking\View\Item::shortcode( [] );
	}

	public function setUpItemList( array $params ): void {
		BenchFixture::prepare( $params, [ $this, 'benchItemList' ] );
	}
}
```

`BenchFixture::get()` returns ids of an item, its location and the user owning the bookings.

## Limits of this version

- The suite uses phpbench's `local` executor: all subjects share one PHP process and one fixture, which is what makes it fast.
  The local executor records time only, no memory.
- The WordPress test library deletes all posts when it boots, so the fixture is rebuilt on every `composer bench` run.
  Full run with 5 iterations, measured in a 4-core CI-like container: `small` 25 s, `medium` 1.5 min, `large` about 15 min
  (4 of them building the fixture, `[cb_items_table]` alone takes 15 s uncached).
  Use `--filter` and `--iterations` for quick checks.
- Timings from different machines are not comparable; the analysis keeps them apart.

## Next steps (target version)

- CI: upload `results.jsonl` as artifact and post the cache matrix and comparison in the existing benchmark PR comment.
- Query counts and peak memory per variant as extra metrics.
- A `saved` cache mode: invalidate like a real booking does (`savePostActions`) instead of clearing everything.
- Persistent fixture (database snapshot keyed by fixture size) to skip rebuilding the `large` fixture.
- More subjects: map availability, REST/GBFS endpoints, booking submission.
- Cross-machine normalisation with the phpbench sampler baselines; HTML report with trend charts.
