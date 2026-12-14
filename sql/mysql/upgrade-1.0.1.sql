-- exp_sso 1.0.0 -> 1.0.1 (mysql): the time columns become 64-bit (bigint), so that dates after 2038-01-19 fit.
-- The same as ./console ext:exp_sso:schema --upgrade, which only changes what is still 32-bit.
-- Safe to run twice: a column that is already bigint is rewritten to the same type.

ALTER TABLE expsso_nonce MODIFY expires bigint(20) NOT NULL DEFAULT '0', MODIFY used bigint(20) NOT NULL DEFAULT '0';
ALTER TABLE expsso_rate MODIFY window_start bigint(20) NOT NULL DEFAULT '0';
ALTER TABLE expsso_logout MODIFY epoch bigint(20) NOT NULL DEFAULT '0';
ALTER TABLE expsso_hive MODIFY created bigint(20) NOT NULL DEFAULT '0', MODIFY last_ok bigint(20) NOT NULL DEFAULT '0';
ALTER TABLE expsso_outbox MODIFY created bigint(20) NOT NULL DEFAULT '0', MODIFY next_try bigint(20) NOT NULL DEFAULT '0', MODIFY sent bigint(20) NOT NULL DEFAULT '0';
ALTER TABLE expsso_inbox MODIFY received bigint(20) NOT NULL DEFAULT '0';
ALTER TABLE expsso_userstate MODIFY updated bigint(20) NOT NULL DEFAULT '0';
