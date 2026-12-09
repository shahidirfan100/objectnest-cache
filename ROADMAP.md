# ObjectNest Cache roadmap

## Now (1.0.3 candidate)

- Preserve the working drop-in during reconnects and refuse incomplete templates. Evidence: the 1.0.2 installer deletes the old file before attempting replacement; the replacement test checks that the live path is never deleted first.
- Apply the same ownership check to install, disconnect, and uninstall. An unknown file or link should be left alone.

## Next (1.0.4 proposal)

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

## WordPress 7.2 compatibility and next audit priority

[Redis Object Cache](https://wordpress.org/plugins/redis-cache/): Redis Object Cache focuses on Redis. Emphasize ObjectNest's alternative backends and ownership checks: verify foreign drop-ins are preserved and both supported backends recover without losing data outside their cache scope.

Keep WordPress compatibility claims tied to the exact release and checkout exercised by GitHub Actions. Runtime, security, and performance evidence should be reported separately.
