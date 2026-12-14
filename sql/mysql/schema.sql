-- exp_sso: the tables expsso_nonce, expsso_rate, expsso_logout, expsso_hive, expsso_outbox, expsso_inbox, expsso_userstate (mysql).
-- Generated from expSsoSchema::definition() by ./console ext:exp_sso:schema --write-files with the
-- kernel's schema handler; ./console ext:exp_sso:schema --install creates the same tables.

CREATE TABLE expsso_nonce (
  audience varchar(255) NOT NULL DEFAULT '',
  expires bigint(20) NOT NULL DEFAULT '0',
  jti varchar(64) NOT NULL DEFAULT '',
  kind varchar(16) NOT NULL DEFAULT '',
  used bigint(20) NOT NULL DEFAULT '0',
  PRIMARY KEY ( jti ),
  KEY expsso_nonce_used ( used )
) ENGINE=InnoDB;

CREATE TABLE expsso_rate (
  bucket varchar(64) NOT NULL DEFAULT '',
  hits int(11) NOT NULL DEFAULT '0',
  window_start bigint(20) NOT NULL DEFAULT '0',
  PRIMARY KEY ( bucket )
) ENGINE=InnoDB;

CREATE TABLE expsso_logout (
  epoch bigint(20) NOT NULL DEFAULT '0',
  user_key varchar(150) NOT NULL DEFAULT '',
  PRIMARY KEY ( user_key )
) ENGINE=InnoDB;

CREATE TABLE expsso_hive (
  created bigint(20) NOT NULL DEFAULT '0',
  enabled int(11) NOT NULL DEFAULT '0',
  host varchar(255) NOT NULL DEFAULT '',
  id int(11) NOT NULL AUTO_INCREMENT,
  kid varchar(32) NOT NULL DEFAULT '',
  last_error varchar(255) NOT NULL DEFAULT '',
  last_ok bigint(20) NOT NULL DEFAULT '0',
  url varchar(512) NOT NULL DEFAULT '',
  PRIMARY KEY ( id ),
  UNIQUE KEY expsso_hive_host ( host )
) ENGINE=InnoDB;

CREATE TABLE expsso_outbox (
  attempts int(11) NOT NULL DEFAULT '0',
  created bigint(20) NOT NULL DEFAULT '0',
  event varchar(32) NOT NULL DEFAULT '',
  event_id varchar(64) NOT NULL DEFAULT '',
  hive_id int(11) NOT NULL DEFAULT '0',
  id int(11) NOT NULL AUTO_INCREMENT,
  last_error varchar(255) NOT NULL DEFAULT '',
  next_try bigint(20) NOT NULL DEFAULT '0',
  payload longtext,
  sent bigint(20) NOT NULL DEFAULT '0',
  state int(11) NOT NULL DEFAULT '0',
  user_id int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( id ),
  UNIQUE KEY expsso_outbox_event ( hive_id, event_id ),
  KEY expsso_outbox_due ( state, next_try )
) ENGINE=InnoDB;

CREATE TABLE expsso_inbox (
  event varchar(32) NOT NULL DEFAULT '',
  event_id varchar(64) NOT NULL DEFAULT '',
  received bigint(20) NOT NULL DEFAULT '0',
  remote_id varchar(100) NOT NULL DEFAULT '',
  sender varchar(255) NOT NULL DEFAULT '',
  PRIMARY KEY ( sender, event_id ),
  KEY expsso_inbox_received ( received )
) ENGINE=InnoDB;

CREATE TABLE expsso_userstate (
  fingerprint varchar(64) NOT NULL DEFAULT '',
  updated bigint(20) NOT NULL DEFAULT '0',
  user_id int(11) NOT NULL DEFAULT '0',
  PRIMARY KEY ( user_id )
) ENGINE=InnoDB;

