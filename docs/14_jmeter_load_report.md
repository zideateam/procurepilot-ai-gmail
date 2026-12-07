# Phase 15 JMeter load report

## Safe scope

`tests/load/procurepilot_gmail.jmx` targets a local Laravel URL and contains no
Gmail endpoint, OAuth token, OpenAI key, personal email, or live Render URL.
The Sync Now sampler is disabled by default. Before each run, use synthetic
accounts and fake adapters only.

## Planned stages

| Stage | Virtual users | Warmup | Measurement |
| --- | ---:| ---:| ---:|
| 1 | 1 | 30 s | 2 min |
| 2 | 10 | 60 s | 5 min |
| 3 | 25 | 90 s | 5 min |
| 4 | 50 | 120 s | 5 min |

## Run command

```powershell
jmeter -n -t tests\load\procurepilot_gmail.jmx -Jhost=localhost -Jport=8000 -l tests\load\results.jtl -e -o tests\load\report
```

## Actual results

A safe local JMeter CLI run completed on 2026-12-07 at 19:55:08 BDT using the
synthetic plan. The console summary reported two samples in two seconds:

| Metric | Observed value |
| --- | ---: |
| Samples | 2 |
| Throughput | 1.2 requests/second |
| Average | 749 ms |
| Minimum | 619 ms |
| Maximum | 880 ms |
| Errors | 0 (0.00%) |

This was a small smoke run, not a 1/10/25/50-user performance measurement.
p50/p95/p99, CPU, memory, disk, and warmup observations remain **NOT
MEASURED** because they were not present in the observed console output.

Do not substitute a real Gmail/OpenAI/Render test for these measurements.
