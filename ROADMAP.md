# ObjectNest Cache roadmap

## WordPress.org priorities for 12 December 2026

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
