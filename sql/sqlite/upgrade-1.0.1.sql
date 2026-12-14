-- exp_sso 1.0.0 -> 1.0.1 (sqlite): nothing to change.
-- SQLite stores every value of an INTEGER(11) column in up to 8 bytes: the width in the declaration is not a limit,
-- so the tables of 1.0.0 already hold dates after 2038-01-19. New tables declare the time columns as INTEGER.
-- ./console ext:exp_sso:schema --upgrade reports PASS without changing anything. To see it for yourself:

SELECT typeof( 4102444800 ) AS stored_as, 4102444800 AS year_2100;
