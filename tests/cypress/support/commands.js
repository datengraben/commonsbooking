// cypress/support/commands.js
Cypress.Commands.add('waitForWordPressReady', () => {
    // Simple check if WordPress is reachable
    cy.request({
        url: '/',
        timeout: 60000,
        retryOnStatusCodeFailure: true,
        retryOnNetworkFailure: true,
        retries: 5,
    }).then((response) => {
        expect(response.status).to.equal(200);
    });
});

Cypress.Commands.add('loginAs', (userType = 'admin') => {
    const username = userType;
    const password = Cypress.env('wpPassword');

    cy.visit('/wp-login.php', {
        timeout: 120000, // 2 minutes for CI
        failOnStatusCode: false,
    });

    cy.wait(2000); //2 seconds so login form is completely present

    cy.get('#user_login', { timeout: 30000 }).type(username);
    cy.get('#user_pass').type(password);
    cy.get('#wp-submit').click();

    // Final check
    cy.url({ timeout: 30000 }).should('include', '/wp-admin/');
});

Cypress.Commands.add('logout', () => {
    cy.visit('/wp-admin');
    cy.get('body').then(($body) => {
        if ($body.find('#wpadminbar').length !== 0) {
            cy.get('#wp-admin-bar-my-account').invoke('addClass', 'hover');
            cy.get('#wp-admin-bar-logout > a').click();
        }
    });
});

/**
 * Accessibility golden master.
 *
 * Compares the accessibility snapshot of the current page against
 * tests/cypress/a11y-snapshots/<name>.txt. Update baselines with
 * `npm run cypress:a11y:update` after reviewing the diff.
 *
 * @see support/a11y-snapshot.js for options (include, exclude, collapse, masks)
 */
const { buildA11ySnapshot } = require('./a11y-snapshot');

Cypress.Commands.add('matchA11ySnapshot', (name, options = {}) => {
    cy.task('a11yAxeSource', null, { log: false })
        .then((axeSource) => {
            cy.window({ log: false }).then((win) => {
                if (!win.axe) win.eval(axeSource);
                return buildA11ySnapshot(win, options);
            });
        })
        .then((actual) =>
            cy.task(
                'a11yCompareSnapshot',
                { name, actual, update: !!Cypress.env('A11Y_UPDATE') },
                { log: false },
            ),
        )
        .then((result) => {
            Cypress.log({ name: 'a11ySnapshot', message: `${name}: ${result.status}` });
            if (result.status === 'mismatch') {
                throw new Error(
                    `Accessibility snapshot "${name}" changed.\n` +
                        `Review the diff; if the change is intended run "npm run cypress:a11y:update" and commit ${result.file}.\n\n` +
                        result.diff,
                );
            }
            if (result.status === 'missing') {
                throw new Error(
                    `No committed accessibility baseline for "${name}". ` +
                        `Generated ${result.file} - review and commit it.`,
                );
            }
        });
});
