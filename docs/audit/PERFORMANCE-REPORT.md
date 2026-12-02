# Performance report — SubjectsPlus 4.8.0 vs 4.7.2-jgu.81

Measured on the same machine and the same MariaDB database, both builds served by the same Apache
(baseline on port 8081, 4.8.0 on 8080). Front end: Chromium 141 via Playwright, cold cache per run,
median of 5 runs. Server: median and 90th percentile time-to-first-byte of 30 requests (curl).
Local loopback, so network latency is not represented; compare the builds, not the absolute numbers.

## Front end (`evidence/performance-baseline.json`, `evidence/performance-4.8.json`)
| Page | Requests (base/4.8) | Failed requests | Transfer KB | CSS KB | JS KB | Load event ms |
|---|---|---|---|---|---|---|
| Home | 17 / 16 | 1 / 0 | 215.8 / 206.0 | 29.2 / 21.8 | 107.9 / 108.9 | 337.7 / 140.5 |
| Guide | 20 / 19 | 1 / 0 | 169.5 / 159.9 | 39.2 / 31.7 | 113.2 / 114.2 | 346.2 / 153.9 |
| Databases A–Z | 16 / 15 | 1 / 0 | 208.6 / 199.0 | 29.2 / 21.8 | 107.9 / 108.9 | 330.2 / 162.4 |
| Staff | 18 / 17 | 1 / 0 | 215.7 / 206.1 | 37.3 / 29.8 | 107.9 / 108.9 | 335.4 / 136.5 |
| FAQ | 15 / 14 | 1 / 0 | 144.1 / 134.5 | 29.2 / 21.8 | 107.9 / 108.9 | 310.9 / 126.1 |
| Search | 16 / 15 | 1 / 0 | 148.0 / 138.3 | 29.2 / 21.8 | 107.9 / 108.9 | 331.5 / 139.6 |

Why the load time dropped by about 55–60 %: the baseline requested Google Fonts from a third-party
server and a stylesheet that answered 404 (SP-DEF-001); 4.8.0 uses system font stacks and makes no
third-party requests. The ~1 KB of extra JavaScript is `display.js` (display preference, menu) and
`guide-print.js`. The generated theme stylesheet (~12.8 KB uncompressed) is versioned and served with
`Cache-Control: public, max-age=31536000, immutable`.

## Server
| Page | Baseline median / p90 ms | 4.8.0 median / p90 ms |
|---|---|---|
| Home | 3.2 / 4.9 | 5.3 / 5.8 |
| Guide | 3.7 / 4.3 | 6.3 / 7.6 |
| Databases A–Z | 6.4 / 7.1 | 7.9 / 9.0 |

4.8.0 adds ~1.5–2.6 ms per page: one query for settings, reading the theme manifests and generating
the theme CSS once to compute its version hash. **Possible optimisation (not done):** derive the
version from the settings' `updated_at` and theme file modification times, and cache manifests.

## Not measured
Large data sets (thousands of guides/records), concurrent load, slow-network (3G) profiles, Lighthouse
scores, database query counts per page (N+1 analysis of legacy code), rich-text editor initialisation time.
