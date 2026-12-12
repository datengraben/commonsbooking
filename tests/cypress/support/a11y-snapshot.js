/**
 * Accessibility golden master: serializes what assistive technology "sees"
 * into a stable, diffable text snapshot.
 *
 * Captured per element (only elements exposed to screen readers):
 *  - landmarks / groups / forms (role + accessible name)
 *  - headings (level + name)
 *  - interactive controls (role + name + states, and whether they are keyboard reachable)
 *  - images (name, or "NO NAME")
 *  - live regions (politeness only, content is dynamic)
 * plus the list of axe-core WCAG 2.1 A/AA violations.
 *
 * Text content that is not an accessible name is ignored on purpose: the
 * snapshot should change when accessibility changes, not when copy changes.
 *
 * Requires axe-core to be loaded in the inspected window (win.axe).
 */

const LANDMARK_ROLES = [
    'banner',
    'navigation',
    'main',
    'region',
    'form',
    'search',
    'complementary',
    'contentinfo',
    'group',
    'dialog',
    'alertdialog',
    'toolbar',
    'menu',
    'menubar',
    'tablist',
    'list',
    'table',
];

const INTERACTIVE_ROLES = [
    'button',
    'link',
    'textbox',
    'searchbox',
    'combobox',
    'listbox',
    'option',
    'checkbox',
    'radio',
    'switch',
    'tab',
    'menuitem',
    'menuitemcheckbox',
    'menuitemradio',
    'slider',
    'spinbutton',
];

const LIVE_ROLES = ['status', 'alert', 'log', 'marquee', 'timer'];

// Elements that cannot be keyboard-focused by design, so "not focusable" is not a finding.
const NATIVE_FOCUS_EXEMPT = ['option'];

const DEFAULT_MASKS = [
    // "Saturday, December 12, 2026, today" / "Samstag, 12. Dezember 2026, heute" -> "<date>, today"
    [/^[^\n]*?\b\d{4}\b,\s*/, '<date>, '],
    [/^[^\n]*?\b\d{4}\b$/, '<date>'],
];

const WCAG_TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];

function normalizeSpace(text) {
    return (text || '').replace(/\s+/g, ' ').trim();
}

function applyMasks(text, masks) {
    return masks.reduce((t, [pattern, replacement]) => t.replace(pattern, replacement), text);
}

function quote(text) {
    return text ? JSON.stringify(text) : 'NO NAME';
}

/**
 * @param {Window} win             window of the page under test (needs win.axe)
 * @param {Object} [options]
 * @param {string[]} [options.include]   CSS selectors of regions to snapshot (default: body)
 * @param {string[]} [options.exclude]   CSS selectors to skip entirely (e.g. theme widgets)
 * @param {string[]} [options.collapse]  CSS selectors whose descendants are reduced to the sorted
 *                                       set of distinct lines (for date-dependent grids like calendars)
 * @param {Array}    [options.masks]     [RegExp, replacement] pairs applied to accessible names
 * @returns {string[]} snapshot lines (without axe violations)
 */
function serializeTree(win, options = {}) {
    const axe = win.axe;
    const doc = win.document;
    const include = options.include && options.include.length ? options.include : ['body'];
    const exclude = options.exclude || [];
    const collapse = options.collapse || [];
    const masks = options.masks || DEFAULT_MASKS;

    const { aria, text, dom } = axe.commons;

    const matchesAny = (el, selectors) => selectors.some((s) => el.matches(s));

    const roleOf = (el) => aria.getRole(el, { noImplicit: false }) || '';

    const nameOf = (el) => applyMasks(normalizeSpace(text.accessibleText(el)), masks);

    const statesOf = (el, role) => {
        const s = [];
        const attr = (n) => el.getAttribute(n);
        if (el.disabled || attr('aria-disabled') === 'true') s.push('disabled');
        if (attr('aria-pressed') && attr('aria-pressed') !== 'false')
            s.push('pressed=' + attr('aria-pressed'));
        if (attr('aria-expanded')) s.push('expanded=' + attr('aria-expanded'));
        if (attr('aria-haspopup') && attr('aria-haspopup') !== 'false') s.push('haspopup');
        if (el.checked || attr('aria-checked') === 'true') s.push('checked');
        if (role === 'option' && (el.selected || attr('aria-selected') === 'true'))
            s.push('selected');
        if (el.required || attr('aria-required') === 'true') s.push('required');
        if (attr('aria-invalid') && attr('aria-invalid') !== 'false') s.push('invalid');
        if (attr('aria-current') && attr('aria-current') !== 'false')
            s.push('current=' + attr('aria-current'));
        if (
            INTERACTIVE_ROLES.includes(role) &&
            !NATIVE_FOCUS_EXEMPT.includes(role) &&
            !s.includes('disabled') &&
            !dom.isInTabOrder(el)
        ) {
            // WCAG 2.1.1: an enabled control that the keyboard cannot reach
            s.push('NOT-KEYBOARD-REACHABLE');
        }
        return s.length ? ' [' + s.join(', ') + ']' : '';
    };

    const describe = (el) => {
        const role = roleOf(el);
        const live = el.getAttribute('aria-live');

        if (role === 'heading') {
            const level = el.getAttribute('aria-level') || (el.tagName.match(/^H(\d)$/) || [])[1];
            return `heading[${level || '?'}] ${quote(nameOf(el))}`;
        }
        if (INTERACTIVE_ROLES.includes(role)) {
            return `${role} ${quote(nameOf(el))}${statesOf(el, role)}`;
        }
        if (role === 'img') {
            return `img ${quote(nameOf(el))}`;
        }
        if (LIVE_ROLES.includes(role) || (live && live !== 'off')) {
            return `live ${role || 'region'} [${live || 'implicit'}]`;
        }
        if (LANDMARK_ROLES.includes(role)) {
            const name = nameOf(el);
            // Lists and tables are only interesting when they carry a name or are landmarks proper
            if ((role === 'list' || role === 'table') && !name) return null;
            return `${role}${name ? ' ' + quote(name) : ''}`;
        }
        return null;
    };

    const walk = (el, depth, out) => {
        if (matchesAny(el, exclude)) return;
        if (!dom.isVisibleToScreenReaders(el)) return;

        const line = describe(el);
        const childDepth = line ? depth + 1 : depth;

        if (matchesAny(el, collapse)) {
            const inner = [];
            Array.from(el.children).forEach((c) => walk(c, 0, inner));
            const distinct = Array.from(new Set(inner.map((l) => l.trim()))).sort();
            out.push('  '.repeat(depth) + (line || 'collapsed') + ` (${distinct.length} distinct)`);
            distinct.forEach((l) => out.push('  '.repeat(childDepth) + '~ ' + l));
            return;
        }

        if (line) out.push('  '.repeat(depth) + line);

        // Do not descend into elements whose content is flattened into their name
        const role = roleOf(el);
        if (['button', 'link', 'heading', 'img', 'option'].includes(role)) return;

        Array.from(el.children).forEach((c) => walk(c, childDepth, out));
    };

    axe.setup(doc);
    try {
        const lines = [];
        include.forEach((selector) => {
            const roots = doc.querySelectorAll(selector);
            lines.push(`# ${selector}` + (roots.length ? '' : ' (NOT FOUND)'));
            roots.forEach((root) => walk(root, 0, lines));
        });
        return lines;
    } finally {
        axe.teardown();
    }
}

/**
 * Runs axe-core on the included regions and returns one line per violated rule.
 * Node counts are omitted on purpose: they depend on data (e.g. number of days shown).
 */
async function serializeViolations(win, options = {}) {
    const include = options.include && options.include.length ? options.include : ['body'];
    const present = include.filter((s) => win.document.querySelector(s));
    if (!present.length) return ['# axe: nothing to check'];
    const context = {
        include: present.map((s) => [s]),
        exclude: (options.exclude || []).map((s) => [s]),
    };
    const result = await win.axe.run(context, {
        runOnly: { type: 'tag', values: options.tags || WCAG_TAGS },
        resultTypes: ['violations'],
    });
    const lines = result.violations.map((v) => `violation ${v.id} [${v.impact}]`).sort();
    return ['# axe ' + (options.tags || WCAG_TAGS).join(',')].concat(
        lines.length ? lines : ['no violations'],
    );
}

async function buildA11ySnapshot(win, options = {}) {
    const tree = serializeTree(win, options);
    const violations = await serializeViolations(win, options);
    return tree.concat([''], violations).join('\n') + '\n';
}

module.exports = { buildA11ySnapshot, serializeTree, serializeViolations, DEFAULT_MASKS };
