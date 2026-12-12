/**
 * Node-side tasks for the accessibility golden master (see support/a11y-snapshot.js).
 *
 * Baselines live in tests/cypress/a11y-snapshots/<name>.txt and are committed.
 * - match:            pass
 * - mismatch:         write <name>.actual.txt next to the baseline and fail with a diff
 * - missing baseline: write it; fail on CI (baseline must be committed), pass locally
 * - A11Y_UPDATE=1:    overwrite baselines with the current snapshot
 */
const fs = require('fs');
const path = require('path');

const SNAPSHOT_DIR = path.join(__dirname, '..', 'a11y-snapshots');

// Minimal LCS line diff; snapshots are small (tens to a few hundred lines)
function lineDiff(expected, actual) {
    const a = expected.split('\n');
    const b = actual.split('\n');
    const m = a.length;
    const n = b.length;
    const lcs = Array.from({ length: m + 1 }, () => new Array(n + 1).fill(0));
    for (let i = m - 1; i >= 0; i--) {
        for (let j = n - 1; j >= 0; j--) {
            lcs[i][j] =
                a[i] === b[j] ? lcs[i + 1][j + 1] + 1 : Math.max(lcs[i + 1][j], lcs[i][j + 1]);
        }
    }
    const out = [];
    let i = 0;
    let j = 0;
    while (i < m && j < n) {
        if (a[i] === b[j]) {
            i++;
            j++;
        } else if (lcs[i + 1][j] >= lcs[i][j + 1]) {
            out.push('- ' + a[i++]);
        } else {
            out.push('+ ' + b[j++]);
        }
    }
    while (i < m) out.push('- ' + a[i++]);
    while (j < n) out.push('+ ' + b[j++]);
    return out.join('\n');
}

function register(on) {
    on('task', {
        a11yAxeSource() {
            return fs.readFileSync(require.resolve('axe-core/axe.min.js'), 'utf8');
        },

        a11yCompareSnapshot({ name, actual, update }) {
            if (!/^[a-z0-9-]+$/.test(name)) {
                throw new Error(`Invalid snapshot name "${name}" (use a-z, 0-9, -)`);
            }
            fs.mkdirSync(SNAPSHOT_DIR, { recursive: true });
            const baselineFile = path.join(SNAPSHOT_DIR, `${name}.txt`);
            const actualFile = path.join(SNAPSHOT_DIR, `${name}.actual.txt`);

            if (update) {
                fs.writeFileSync(baselineFile, actual);
                if (fs.existsSync(actualFile)) fs.unlinkSync(actualFile);
                return { status: 'updated', file: baselineFile };
            }

            if (!fs.existsSync(baselineFile)) {
                fs.writeFileSync(baselineFile, actual);
                return { status: process.env.CI ? 'missing' : 'created', file: baselineFile };
            }

            const expected = fs.readFileSync(baselineFile, 'utf8');
            if (expected === actual) {
                if (fs.existsSync(actualFile)) fs.unlinkSync(actualFile);
                return { status: 'match', file: baselineFile };
            }

            fs.writeFileSync(actualFile, actual);
            return { status: 'mismatch', file: baselineFile, diff: lineDiff(expected, actual) };
        },
    });
}

module.exports = { register, lineDiff };
