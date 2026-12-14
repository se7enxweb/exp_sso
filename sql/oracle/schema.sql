-- exp_sso: the tables expsso_nonce, expsso_rate, expsso_logout, expsso_hive, expsso_outbox, expsso_inbox, expsso_userstate (oracle).
-- Generated from expSsoSchema::definition() by ./console ext:exp_sso:schema --write-files with the
-- kernel's schema handler; ./console ext:exp_sso:schema --install creates the same tables.

CREATE TABLE expsso_nonce (
  audience VARCHAR2(255),
  expires NUMBER(19) DEFAULT 0 NOT NULL,
  jti VARCHAR2(64),
  kind VARCHAR2(16),
  used NUMBER(19) DEFAULT 0 NOT NULL,
  PRIMARY KEY ( jti )
);

CREATE INDEX expsso_nonce_used ON expsso_nonce ( used );

CREATE TABLE expsso_rate (
  bucket VARCHAR2(64),
  hits INTEGER DEFAULT 0 NOT NULL,
  window_start NUMBER(19) DEFAULT 0 NOT NULL,
  PRIMARY KEY ( bucket )
);

CREATE TABLE expsso_logout (
  epoch NUMBER(19) DEFAULT 0 NOT NULL,
  user_key VARCHAR2(150),
  PRIMARY KEY ( user_key )
);

BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_expsso_hive';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE expsso_hive (
  created NUMBER(19) DEFAULT 0 NOT NULL,
  enabled INTEGER DEFAULT 0 NOT NULL,
  host VARCHAR2(255),
  id INTEGER NOT NULL,
  kid VARCHAR2(32),
  last_error VARCHAR2(255),
  last_ok NUMBER(19) DEFAULT 0 NOT NULL,
  url VARCHAR2(512),
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER expsso_hive_id_tr
BEFORE INSERT ON expsso_hive FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_expsso_hive.nextval INTO :new.id FROM dual;
END;
/

CREATE UNIQUE INDEX expsso_hive_host ON expsso_hive ( host );

BEGIN
  EXECUTE IMMEDIATE 'CREATE SEQUENCE se_expsso_outbox';
EXCEPTION WHEN OTHERS THEN
  IF SQLCODE != -955 THEN RAISE; END IF;
END;
/

CREATE TABLE expsso_outbox (
  attempts INTEGER DEFAULT 0 NOT NULL,
  created NUMBER(19) DEFAULT 0 NOT NULL,
  event VARCHAR2(32),
  event_id VARCHAR2(64),
  hive_id INTEGER DEFAULT 0 NOT NULL,
  id INTEGER NOT NULL,
  last_error VARCHAR2(255),
  next_try NUMBER(19) DEFAULT 0 NOT NULL,
  payload CLOB,
  sent NUMBER(19) DEFAULT 0 NOT NULL,
  state INTEGER DEFAULT 0 NOT NULL,
  user_id INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( id )
);

CREATE OR REPLACE TRIGGER expsso_outbox_id_tr
BEFORE INSERT ON expsso_outbox FOR EACH ROW WHEN (new.id IS NULL)
BEGIN
  SELECT se_expsso_outbox.nextval INTO :new.id FROM dual;
END;
/

CREATE INDEX expsso_outbox_due ON expsso_outbox ( state, next_try );

CREATE UNIQUE INDEX expsso_outbox_event ON expsso_outbox ( hive_id, event_id );

CREATE TABLE expsso_inbox (
  event VARCHAR2(32),
  event_id VARCHAR2(64),
  received NUMBER(19) DEFAULT 0 NOT NULL,
  remote_id VARCHAR2(100),
  sender VARCHAR2(255),
  PRIMARY KEY ( sender, event_id )
);

CREATE INDEX expsso_inbox_received ON expsso_inbox ( received );

CREATE TABLE expsso_userstate (
  fingerprint VARCHAR2(64),
  updated NUMBER(19) DEFAULT 0 NOT NULL,
  user_id INTEGER DEFAULT 0 NOT NULL,
  PRIMARY KEY ( user_id )
);

