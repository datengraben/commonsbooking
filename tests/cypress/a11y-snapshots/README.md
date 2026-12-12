# Accessibility golden master baselines

Each `*.txt` file is the committed accessibility snapshot of one page state,
produced by `tests/cypress/e2e/08-a11y-golden-master.cy.js`.

A snapshot lists what assistive technology exposes, not visual output:

- landmarks, groups and headings (with level)
- interactive controls: role, accessible name, states
  (`disabled`, `pressed`, `expanded`, `current`, `required`, ...)
- `NOT-KEYBOARD-REACHABLE` for enabled controls the Tab key cannot reach
- images without a name (`NO NAME`)
- live regions
- axe-core WCAG 2.1 A/AA violations (rule ids)

Date-dependent calendar grids are collapsed to their distinct day states and
dates are masked as `<date>`.

## Workflow

```
npm run env:start && npm run cypress:setup   # once
npm run cypress:a11y                         # compare against baselines
npm run cypress:a11y:update                  # accept current state as new baseline
git diff tests/cypress/a11y-snapshots        # review: every changed line is an a11y change
```

- Mismatch: the test fails with a line diff and writes `<name>.actual.txt`
  (git-ignored; uploaded as CI artifact `a11y-snapshots-*`).
- Missing baseline: written automatically; fails on CI until committed.

Review rule: a diff that removes a name, adds `NOT-KEYBOARD-REACHABLE`, `NO NAME`
or a `violation` line is a regression unless explicitly justified in the PR.
