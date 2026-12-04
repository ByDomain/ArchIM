# 0022. Mutation testing with Infection, outside the gates

- Status: Accepted
- Date: 2026-12-04

## Context

Every new rule and test in ArchIM is proven able to fail by hand: the code is broken on purpose, the check goes red, the
change is reverted
([testing guidelines](../knowledge-base/engineering/testing-guidelines.md#prove-that-the-test-can-fail)). That proves
the check a change adds; it does not show the assertions nobody thought were missing: an untested boundary (`<`
against `<=`), a return value no test reads, a call whose removal no test notices.

A mutation tool finds those: it changes the production code in small ways and reruns the tests that cover the change;
a mutant that survives points at a missing or weak test. Infection is the mutation tool for PHP. Measured on the
library packages (Infection 0.35.15, PHP 8.5, PHPUnit 13, pcov), the unit tier of all nine packages with tests takes
about two minutes in total, with a covered code MSI between 75% (Messaging) and 89% (Party).

What it cannot see in ArchIM:

- rules held by attributes (`#[Distributed]`, `#[Deduplicated]`, `#[Asynchronous]`, `#[DbalTransaction]`), which its
  mutators do not remove, and rules in SQL strings (`LEAST`, `ON CONFLICT … WHERE`), which are strings to it; the
  architecture tests and the hand mutations keep covering them;
- code reached only by the integration group (the DBAL adapters): mutants run with every covering test, and the
  integration group takes minutes, so it is left out.

[ADR 0015](./0015-tests-on-the-lowest-and-highest-dependencies.md) keeps no lock file and tests on the lowest and the
highest dependencies: a development tool with many dependencies of its own, in the root `require-dev`, would narrow
what Composer can resolve for the packages.

## Options

1. **Infection in the root `require-dev`**, run in every CI build with a minimum score.
2. **Infection as a pinned PHAR, outside the dependencies**, run per package on the unit tier, nightly and on demand,
   with no minimum score; surviving mutants are reviewed by judgement.
3. **Infection through phive**: a verified PHAR as well, but one more tool and a GPG keyring to install in CI.
4. **Infection in a `tools/` Composer project of its own**: out of the packages' dependencies, but without a lock file
   ([ADR 0015](./0015-tests-on-the-lowest-and-highest-dependencies.md)) its version and dependencies drift, and with
   one it is the only lock in the repository.
5. **No mutation tool**: hand mutations only.

## Decision

Option 2.

- `mutation-testing.php` (`composer mutation`, or `composer mutation -- <package> …`) downloads the Infection PHAR of a
  pinned version into `var/tools/` and checks it against a pinned SHA-256; the release's signature is verified when
  the version and the hash are changed together. Infection never enters a `composer.json`.
- Every library package with tests is mutated on its own, with its own `phpunit.xml.dist` (the integration group
  excluded) and `--only-covering-test-cases`, with Infection's default mutators. The configuration and the reports
  (text, HTML, JSON summary) are written to `var/infection/<package>/`. Only covered code is mutated.
- `.github/workflows/mutation.yml` runs it nightly on `master` and on demand (all packages or named ones). It is not a
  required check and has no minimum score: it fails only when Infection could not run. The score per package goes to
  the job summary, the reports to the `mutation-reports` artifact.
- Hand mutations stay: they prove the rule a change adds, including the rules held by attributes and SQL, and are
  reported in the review of the change.

## Consequences

- Weak assertions in the domain code become visible without slowing down pull requests or the gates.
- A score is a signal, not a target: an equivalent mutant (one no test can tell apart) is left alone, never covered by
  a test written to kill it. A minimum score can be added once the surviving mutants have been reviewed and the numbers
  are stable; that is a new decision, and such a score would be a signal of the nightly run (an alert when a package
  drops below it), never a gate on pull requests.
- Updating Infection is a change of the pinned version and hash in `mutation-testing.php`, after verifying the
  signature of the release.
- The DBAL adapters remain covered by integration tests and hand mutations only.

## Next evolution step

Review the surviving mutants of each package and strengthen the tests where a mutant shows a real gap
([roadmap, phase 8](../knowledge-base/target-model/roadmap.md#phase-8--mutation-testing)); then decide whether the
nightly run signals a package whose score drops below a minimum.
