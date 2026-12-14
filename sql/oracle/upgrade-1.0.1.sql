-- exp_sso 1.0.0 -> 1.0.1 (oracle): nothing to change.
-- The time columns of 1.0.0 are INTEGER, which Oracle stores as NUMBER(38): wider than 64 bits, so they already hold
-- dates after 2038-01-19. New tables declare them NUMBER(19). (Oracle refuses to narrow a column that holds data,
-- and there is no need to.) ./console ext:exp_sso:schema --upgrade reports PASS without changing anything.
-- To see the precision of the columns (empty = NUMBER(38) / INTEGER):

SELECT LOWER(table_name) AS table_name, LOWER(column_name) AS column_name, data_type, data_precision
  FROM user_tab_columns WHERE table_name LIKE 'EXPSSO%' ORDER BY table_name, column_name;
