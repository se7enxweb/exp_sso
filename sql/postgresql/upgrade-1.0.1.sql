-- exp_sso 1.0.0 -> 1.0.1 (postgresql): the time columns become 64-bit (bigint), so that dates after 2038-01-19 fit.
-- The same as ./console ext:exp_sso:schema --upgrade, which only changes what is still 32-bit.
-- Safe to run twice: a column that is already bigint keeps its type. Defaults and NOT NULL stay as they are.

ALTER TABLE expsso_nonce ALTER COLUMN expires TYPE bigint, ALTER COLUMN used TYPE bigint;
ALTER TABLE expsso_rate ALTER COLUMN window_start TYPE bigint;
ALTER TABLE expsso_logout ALTER COLUMN epoch TYPE bigint;
ALTER TABLE expsso_hive ALTER COLUMN created TYPE bigint, ALTER COLUMN last_ok TYPE bigint;
ALTER TABLE expsso_outbox ALTER COLUMN created TYPE bigint, ALTER COLUMN next_try TYPE bigint, ALTER COLUMN sent TYPE bigint;
ALTER TABLE expsso_inbox ALTER COLUMN received TYPE bigint;
ALTER TABLE expsso_userstate ALTER COLUMN updated TYPE bigint;
