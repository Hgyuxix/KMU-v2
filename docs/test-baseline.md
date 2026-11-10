# Test Baseline
## Baseline Result
| Metric | Value |
|--------|-------|
| Tests passed | 116 |
| Tests failed | 31 |
| Total assertions | 1860 |
| Test suite exit code | Non-zero (failures present) |

## Failing Test Classes (Pre-Existing)
The following test classes contain failures. These are pre-existing and unrelated to the QR/verification work to be done in Blok 2:

1. Tests\Unit\TestingEnvironmentTest — phpunit configuration error
2. Tests\Feature\NikOrangTuaValidationTest — session error assertions (assertSessionHasErrors)
3. Tests\Feature\OcrHardeningTest — session + rate limit (419 vs 429) mismatches
4. Tests\Feature\PermohonanAuthorizationTest — role authorization (403 vs 200) mismatches
5. Tests\Feature\SecurityHardeningTest — session + rate limit (419 vs 403) mismatches
6. Tests\Feature\WorkflowStageHardeningRegressionTest — session + rate limit + workflow assertion mismatches

## Notable Observations
- Tests\Feature\VerifikasiTokenTest is not in the failure list — the QR/token tests pass with the current implementation.
- Most failures relate to assertSessionHasErrors expecting specific error keys and HTTP rate-limit status codes (419 vs 403 vs 429).
- No test currently covers suspend or dicabut status behavior on the public verification page.

## Purpose
This baseline allows Blok 2 and Blok 8 to distinguish pre-existing failures from new regressions introduced by the QR/verification and pencabutan changes.
