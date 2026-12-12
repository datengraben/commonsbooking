/**
 * Accessibility golden master for the public booking UI.
 *
 * Each test serializes what a screen reader exposes (roles, names, states,
 * keyboard reachability, live regions, axe WCAG 2.1 AA violations) and compares
 * it to a committed baseline in tests/cypress/a11y-snapshots/.
 *
 * Intended change?  npm run cypress:a11y:update  -> review git diff -> commit.
 */

const CALENDAR_URL = '/?cb_item=basictest-noadmin&cb-location=32';

const calendarRegions = {
    include: [
        '#litepicker',
        '#cb-calendar-status',
        '#booking-form-container',
        '#cb-colorkey-legend',
    ],
    // Day grids depend on the current date: keep only the distinct day states
    collapse: ['.container__days'],
};

describe('accessibility golden master', () => {
    context('logged out', () => {
        it('item page', () => {
            cy.visit('/?cb_item=basictest-noadmin');
            cy.matchA11ySnapshot('item-page-logged-out', {
                include: ['.cb-wrapper', '.cb-notice', '.cb-status'],
            });
        });

        it('location page', () => {
            cy.visit('/?cb_location=basictest-koln-dom-locmap-noadmin');
            cy.matchA11ySnapshot('location-page-logged-out', {
                include: ['.cb-wrapper', '.cb-notice', '.cb-status'],
                // Leaflet map tiles and controls are third-party
                exclude: ['.leaflet-container'],
            });
        });

        it('cb_items shortcode', () => {
            cy.visit('/?page_id=13');
            cy.get('.cb-shortcode-items').should('be.visible');
            cy.matchA11ySnapshot('shortcode-items', { include: ['.cb-shortcode-items'] });
        });

        it('cb_locations shortcode', () => {
            cy.visit('/?page_id=15');
            cy.get('.cb-shortcode-locations').should('be.visible');
            cy.matchA11ySnapshot('shortcode-locations', { include: ['.cb-shortcode-locations'] });
        });
    });

    context('subscriber', () => {
        beforeEach(() => {
            cy.loginAs('subscriber');
        });

        it('booking calendar, nothing selected', () => {
            cy.visit(CALENDAR_URL);
            cy.get('#litepicker .day-item[aria-label]').should('exist');
            cy.matchA11ySnapshot('calendar-initial', calendarRegions);
        });

        it('booking calendar, range selected', () => {
            cy.visit(CALENDAR_URL);
            cy.get('#litepicker .day-item[aria-label]').should('exist');
            cy.get('#litepicker .day-item:not([aria-disabled])').first().click();
            cy.get('#litepicker .is-start-date')
                .nextAll('.day-item:not([aria-disabled])')
                .first()
                .click();
            cy.get('#booking-form > [type="submit"]').should('not.be.disabled');
            cy.matchA11ySnapshot('calendar-range-selected', calendarRegions);
        });
    });
});
