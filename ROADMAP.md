# ObjectNest Cache roadmap

## 1.1.1 candidate

The first administrator visit to either dashboard now upgrades a verified 1.0.4 Memcached drop-in. This supersedes the manual reconnect step below. Keep the active endpoint, saved options, unrelated files and existing 1.1.0 connection IDs intact. Test a failed replacement, a successful upgrade, one reload and a second visit with no rewrite. Confirm the manual recovery path on a host with restricted filesystem permissions before publication. The reported WP Rocket timing has no confirmed cause.

## 1.1.0 release candidate · 18 December 2026

[Pull request #7](https://github.com/shahidirfan100/objectnest-cache/pull/7) targets shared Memcached hosting. The last version on main when this work started was 1.0.4. This entry tracks the candidate. Publication is a separate step.

### Changes and upgrade

- Clear the installation’s cache by changing the prefix used for subsequent reads and writes. No Memcached flush_all command is needed. The marker uses a generated connection ID, cache salt, database name and table prefix. Reconnecting starts a fresh cache so an earlier connection cannot supply outdated options. Web nodes for one installation must share the generated drop-in. In-flight requests can finish with the previous prefix. Old items occupy space until expiry or eviction.
- Each independent installation sharing a pool should have a distinct WP_CACHE_KEY_SALT. One clear covers the whole installation, including network sites. This scope does not establish multisite compatibility.
- On upgrade, verify the saved host, port and fallback choice, then select Reconnect. The dashboard blocks clearing with a legacy Memcached drop-in. Other callers can still issue a pool-wide flush through the old drop-in until replacement. A nonzero delay returns false with the new drop-in.
- If the server check fails, the dashboard distinguishes the installed Memcached drop-in from active disk storage. A failed connection attempt can install disk fallback. Retry Memcached switches back after recovery.
- For rollback, disconnect the new drop-in first. Restore the previous plugin with object caching disconnected. Do not restore a stale drop-in or use the older pool-wide clear on a shared server.

### Acceptance evidence

- [Initial integration run](https://github.com/shahidirfan100/objectnest-cache/actions/runs/50284063739) passed WordPress 5.8 and 6.0 with PHP 7.4, 6.1 with PHP 8.0 and 7.2 with PHP 8.3. Plugin Check ran in update mode on 7.2.
- A second cache instance used the same Memcached server and salt with another table prefix. Its value survived dashboard and WordPress API clears. The isolated suite also covers failed marker writes, marker eviction and delayed requests.
- The unrelated drop-in fixture retained SHA-256 `eccbdc1b11a0b21419a35d2f89c7b3ca202ea40a4ffd684e987e6fe90e14dd2d` through connect, disk replacement, clear, disconnect and uninstall. Its comment intentionally mentions ObjectNest.
- [Candidate 3015092](https://github.com/shahidirfan100/objectnest-cache/actions/runs/50285440572) passed all five jobs with ZIP installs. The PHP 8.4 job used WordPress 7.2. The 1.0.4 upgrade preserved the saved fallback, blocked the legacy clear, dropped the old key and allowed clearing after reconnect. The initial upgrade failure led to the fresh connection ID.
- Chrome signed in directly to the plugin page with administrator, editor, author, contributor and subscriber accounts on both backends. The administrator could cancel and confirm clearing. The other roles received HTTP 403. Invalid nonces were rejected. Width checks at 390 and 1440 pixels and the plugin debug log check passed. These were automated sessions.
- The [recovery fixture](https://github.com/shahidirfan100/objectnest-cache/actions/runs/50285440572/job/155102055076) measured 2.19 ms to build status on a refused localhost connection, 1.41 ms on disk and 2.10 ms after recovery. Writing 100 one-KiB items took 24.25 ms. Reconnecting took 2.76 ms. These are single CI samples of individual functions, not page-load benchmarks.

- A repeat browser run intermittently missed Clear immediately after WP-CLI switched backends. CI now revalidates PHP files on each request and checks the visible backend name. On a production site allow the host’s OPcache revalidation interval before retrying. Verify the label and controls together.

### Remaining release checks

1. Require the automated in-place 1.0.4 upgrade test to pass on the release commit. Confirm that the old dashboard clear is blocked and Reconnect preserves settings. Check a second site with identical table prefixes and independent salts.
2. After publication, install the actual WordPress.org ZIP on a clean site and repeat the foreign-file hash check. Compare the shipped file list with the reviewed ZIP.
3. Ask five new administrators to identify the active backend, explain what Clear affects and restore Memcached after fallback. Record task completion and incorrect answers before changing the wording.

### Next development priorities

1. **Recovery under load.** Measure full wp-admin request latency at the median and 95th percentile across 100 healthy, refused and timed-out requests each. Track disk bytes and reconnect duration separately. Confirm that option changes made during fallback survive the return to Memcached before recommending unattended switching.
2. **Multisite.** Exercise network activation, blog switching, global groups and access by site administrators. Decide who may reconnect or clear a network-wide drop-in before advertising support.
3. **Directory positioning.** [Memcached Object Cache](https://wordpress.org/plugins/memcached/) uses PECL memcache and [SQLite Object Cache](https://wordpress.org/plugins/sqlite-object-cache/) uses SQLite3. Show the PECL memcached requirement, installation-wide clear and manual recovery in the first screenshot. Run the listing experiment below after publication. Keep comparisons about supported operations until comparable workloads have been measured.

## Historical WordPress.org priorities for 12 December 2026

GitHub readme stable tag **1.0.4**. [Directory snapshot](https://wordpress.org/plugins/objectnest-cache/) **1.0.4**, 10+ active installations.

Help a host identify the active backend and understand when disk storage is in use. Document the PHP extension required for each route.

### Alternatives a user might consider

| Directory listing | Documented workflow | Active installs |
| --- | --- | --- |
| [Listing](https://wordpress.org/plugins/memcached/) | Memcached Object Cache connects WordPress to a Memcached server using the memcache extension. | 10+ |
| [Listing](https://wordpress.org/plugins/sqlite-object-cache/) | SQLite Object Cache offers local persistence using SQLite3. | 10,000+ |

These are published descriptions and rounded install bands observed on the review date. They do not measure search position or comparative performance.

### Next two decisions

1. **First release check** — On a disposable install, verify the directory ZIP preserves an unrelated drop-in during connect, replacement and uninstall. Record the original file hash.
2. **Next milestone** — Test a shared pool with two isolated fixtures. Document the actual flush scope before recommending it. Report offline admin latency, disk writes and recovery time separately.

### Listing experiment

- **Proposed short description** — Connect WordPress to Memcached, verify the active object cache and see when disk fallback is in use.
- **First screenshot** — Show healthy Memcached, an unavailable service and a restored connection. Name the active backend on each screen.
- **FAQ to answer** — How do I know which cache backend WordPress is using?

Record the first 20 WordPress.org results for “Memcached WordPress disk fallback” in the same locale each week for eight weeks. Record absence as outside the first 20. Keep the slug fixed. Compare four weeks before and after the description change, log release dates and track the public install band. Treat 20+ active installs as a planning target, not a prediction. If visibility improves without a band change, observe five first-time users attempting the pictured task before adding features.

## Earlier 1.0.3 acceptance criteria

- Preserve the working drop-in during reconnects and refuse incomplete templates. Evidence: the 1.0.2 installer deletes the old file before attempting replacement; the replacement test checks that the live path is never deleted first.
- Apply the same ownership check to install, disconnect, and uninstall. An unknown file or link should be left alone.

## 1.0.4 checks to retain

- Verify whether repeated connection probes measurably slow wp-admin when Memcached is offline; measure healthy and timeout cases before changing probe behavior.
- Add a disposable shared-pool integration case. The current flush warning describes a pool-wide operation; do not promise per-site isolation without proving it.
- Add a release packaging check to the existing integration workflow and verify the ZIP omits development files.

## Later (no date)

- Test network-activated multisite and document operator requirements before making compatibility claims. The drop-in is shared at the installation level.
- Compare persistent disk and Memcached on a representative workload. Report hit rate, request latency, and filesystem I/O independently.

## Won't do

- Add page caching or CDN controls. W3 Total Cache and LiteSpeed Cache already serve that use case; ObjectNest is for the object-cache layer.

## Directory comparison

WordPress.org directory API snapshot, December 2, 2026. Installs are directory bands. Rating is shown as the directory's 0–100 score. Minimums are WordPress / PHP. Alternatives include specialist backends and broad plugins that already offer object caching.

| Plugin | Installs | Rating | Updated | Minimums | Pricing |
| --- | ---: | ---: | --- | --- | --- |
| [ObjectNest Cache](https://wordpress.org/plugins/objectnest-cache/) | 10+ | No ratings | Oct 23 | 5.8 / 7.4 | Free |
| [Redis Object Cache](https://wordpress.org/plugins/redis-cache/) | 500,000+ | 90 | Nov 26 | 4.6 / 7.2 | Free; separate premium product |
| [Docket Cache](https://wordpress.org/plugins/docket-cache/) | 20,000+ | 98 | Oct 31 | 5.4 / 7.2.5 | Free directory plugin |
| [SQLite Object Cache](https://wordpress.org/plugins/sqlite-object-cache/) | 10,000+ | 100 | Oct 21 | 5.9 / 5.6 | Free directory plugin |
| [W3 Total Cache](https://wordpress.org/plugins/w3-total-cache/) | 800,000+ | 88 | Nov 26 | 6.2 / 7.4 | Free and Pro |
| [LiteSpeed Cache](https://wordpress.org/plugins/litespeed-cache/) | 7,000,000+ | 96 | Nov 24 | 6.0 / 7.4 | Free plugin; some server/services may have separate costs |

| Job | ObjectNest | Redis Object Cache | Docket Cache | SQLite Object Cache | W3 Total Cache | LiteSpeed Cache |
| --- | --- | --- | --- | --- | --- | --- |
| Main documented object-cache backend | Memcached | Redis | PHP files with OPcache | SQLite | Multiple, including Memcached and Redis | External object cache, including Memcached and Redis |
| Use persistent local file-backed storage without a Memcached server | Disk fallback | Not its primary backend | Yes | Yes, with SQLite | Disk option | Not its primary object-cache mode |
| Combine with page caching in one plugin | No | No | No | No | Yes | Yes |

The [WordPress Transients API documentation](https://developer.wordpress.org/apis/transients/) notes that persistent object caching changes where transients are stored. That makes compatibility checks more valuable than adding unmeasured performance claims. The next release should prioritize integration coverage and operational safety over feature parity.

## Browser QA release gate (December 2026)

- Extend the existing Chrome role, upgrade, both-backend and six-width checks with uncaught JavaScript, console errors and unexpected failed network/HTTP responses, a 30-second local load ceiling, DevTools performance samples and trace artifacts. Exact HTTP 403 permission checks remain separately asserted.
- Preserve the existing GitHub release workflow's exact-commit CI dependency. A failed browser step blocks release; retain diagnostics for investigation and confirm a green rerun before merging. These tests are isolated fixtures, not production performance benchmarks or a complete accessibility audit.
