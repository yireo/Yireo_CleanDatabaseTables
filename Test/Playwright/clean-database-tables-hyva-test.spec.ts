import {test, defineCleanDatabaseTablesTests} from '@yireo-cleandatabasetables/clean-database-tables';

/**
 * Runs the db:table:* commands and checks that the storefront of the Hyva theme keeps working
 *
 * See clean-database-tables-test.spec.ts for Luma
 */
test.describe('Clean database tables commands (Hyva)', function () {
    defineCleanDatabaseTablesTests('hyva');
});
