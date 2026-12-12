const { defineConfig } = require('cypress');
const a11ySnapshotTasks = require('./plugins/a11y-snapshot-tasks');

module.exports = defineConfig({
    fixturesFolder: 'tests/cypress/fixtures',
    screenshotsFolder: 'tests/cypress/screenshots',
    videosFolder: 'tests/cypress/videos',
    downloadsFolder: 'tests/cypress/downloads',
    pageLoadTimeout: 1200000,
    env: {
        wpAdmin: 'admin',
        wpSubscriber: 'subscriber',
        wpPassword: 'password',
    },
    e2e: {
        baseUrl: 'http://localhost:1001/',
        setupNodeEvents(on, config) {
            a11ySnapshotTasks.register(on);
            return config;
        },
        video: false,
        specPattern: 'tests/cypress/e2e/**/*.cy.{js,jsx,ts,tsx}',
        supportFile: 'tests/cypress/support/e2e.js',
    },
});
