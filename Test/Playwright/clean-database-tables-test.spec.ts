import {test, defineCleanDatabaseTablesTests} from '@yireo-cleandatabasetables/clean-database-tables';

/**
 * Runs the db:table:* commands and checks that the storefront of the Luma theme keeps working
 *
 * See clean-database-tables-hyva-test.spec.ts for Hyva
 */
test.describe('Clean database tables commands (Luma)', function () {
    defineCleanDatabaseTablesTests('luma');
});
