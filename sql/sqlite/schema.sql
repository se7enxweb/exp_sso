-- exp_sso: the tables expsso_nonce, expsso_rate, expsso_logout, expsso_hive, expsso_outbox, expsso_inbox, expsso_userstate (sqlite).
-- Generated from expSsoSchema::definition() by ./console ext:exp_sso:schema --write-files with the
-- kernel's schema handler; ./console ext:exp_sso:schema --install creates the same tables.

CREATE TABLE expsso_nonce (
  audience varchar(255) NOT NULL DEFAULT '',
  expires INTEGER(11) NOT NULL DEFAULT '0',
  jti varchar(64) NOT NULL DEFAULT '',
  kind varchar(16) NOT NULL DEFAULT '',
  used INTEGER(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( jti )
);

CREATE  INDEX expsso_nonce_used ON expsso_nonce  ( used );

CREATE TABLE expsso_rate (
  bucket varchar(64) NOT NULL DEFAULT '',
  hits INTEGER(11) NOT NULL DEFAULT '0',
  window_start INTEGER(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( bucket )
);

CREATE TABLE expsso_logout (
  epoch INTEGER(11) NOT NULL DEFAULT '0',
  user_key varchar(150) NOT NULL DEFAULT '',
  PRIMARY KEY ( user_key )
);

CREATE TABLE expsso_hive (
  created INTEGER(11) NOT NULL DEFAULT '0',
  enabled INTEGER(11) NOT NULL DEFAULT '0',
  host varchar(255) NOT NULL DEFAULT '',
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  kid varchar(32) NOT NULL DEFAULT '',
  last_error varchar(255) NOT NULL DEFAULT '',
  last_ok INTEGER(11) NOT NULL DEFAULT '0',
  url varchar(512) NOT NULL DEFAULT ''
);

CREATE  UNIQUE INDEX expsso_hive_host ON expsso_hive  ( host );

CREATE TABLE expsso_outbox (
  attempts INTEGER(11) NOT NULL DEFAULT '0',
  created INTEGER(11) NOT NULL DEFAULT '0',
  event varchar(32) NOT NULL DEFAULT '',
  event_id varchar(64) NOT NULL DEFAULT '',
  hive_id INTEGER(11) NOT NULL DEFAULT '0',
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  last_error varchar(255) NOT NULL DEFAULT '',
  next_try INTEGER(11) NOT NULL DEFAULT '0',
  payload longtext,
  sent INTEGER(11) NOT NULL DEFAULT '0',
  state INTEGER(11) NOT NULL DEFAULT '0',
  user_id INTEGER(11) NOT NULL DEFAULT '0'
);

CREATE  INDEX expsso_outbox_due ON expsso_outbox  ( state, next_try );

CREATE  UNIQUE INDEX expsso_outbox_event ON expsso_outbox  ( hive_id, event_id );

CREATE TABLE expsso_inbox (
  event varchar(32) NOT NULL DEFAULT '',
  event_id varchar(64) NOT NULL DEFAULT '',
  received INTEGER(11) NOT NULL DEFAULT '0',
  remote_id varchar(100) NOT NULL DEFAULT '',
  sender varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY ( sender, event_id )
);

CREATE  INDEX expsso_inbox_received ON expsso_inbox  ( received );

CREATE TABLE expsso_userstate (
  fingerprint varchar(64) NOT NULL DEFAULT '',
  updated INTEGER(11) NOT NULL DEFAULT '0',
  user_id INTEGER(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( user_id )
);

