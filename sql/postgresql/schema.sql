-- exp_sso: the tables expsso_nonce, expsso_rate, expsso_logout, expsso_hive, expsso_outbox, expsso_inbox, expsso_userstate (postgresql).
-- Generated from expSsoSchema::definition() by ./console ext:exp_sso:schema --write-files with the
-- kernel's schema handler; ./console ext:exp_sso:schema --install creates the same tables.

CREATE TABLE IF NOT EXISTS expsso_nonce (
  audience character varying(255) DEFAULT ''::character varying NOT NULL,
  expires bigint DEFAULT '0' NOT NULL,
  jti character varying(64) DEFAULT ''::character varying NOT NULL,
  kind character varying(16) DEFAULT ''::character varying NOT NULL,
  used bigint DEFAULT '0' NOT NULL
);

CREATE INDEX expsso_nonce_used ON expsso_nonce USING btree ( used );

ALTER TABLE ONLY expsso_nonce ADD CONSTRAINT expsso_nonce_pkey PRIMARY KEY ( jti );

CREATE TABLE IF NOT EXISTS expsso_rate (
  bucket character varying(64) DEFAULT ''::character varying NOT NULL,
  hits integer DEFAULT 0 NOT NULL,
  window_start bigint DEFAULT '0' NOT NULL
);

ALTER TABLE ONLY expsso_rate ADD CONSTRAINT expsso_rate_pkey PRIMARY KEY ( bucket );

CREATE TABLE IF NOT EXISTS expsso_logout (
  epoch bigint DEFAULT '0' NOT NULL,
  user_key character varying(150) DEFAULT ''::character varying NOT NULL
);

ALTER TABLE ONLY expsso_logout ADD CONSTRAINT expsso_logout_pkey PRIMARY KEY ( user_key );

CREATE SEQUENCE IF NOT EXISTS expsso_hive_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;

CREATE TABLE IF NOT EXISTS expsso_hive (
  created bigint DEFAULT '0' NOT NULL,
  enabled integer DEFAULT 0 NOT NULL,
  host character varying(255) DEFAULT ''::character varying NOT NULL,
  id integer DEFAULT nextval('expsso_hive_id_seq'::text) NOT NULL,
  kid character varying(32) DEFAULT ''::character varying NOT NULL,
  last_error character varying(255) DEFAULT ''::character varying NOT NULL,
  last_ok bigint DEFAULT '0' NOT NULL,
  url character varying(512) DEFAULT ''::character varying NOT NULL
);

CREATE UNIQUE INDEX expsso_hive_host ON expsso_hive USING btree ( host );

ALTER TABLE ONLY expsso_hive ADD CONSTRAINT expsso_hive_pkey PRIMARY KEY ( id );

CREATE SEQUENCE IF NOT EXISTS expsso_outbox_id_seq
  START 1
  INCREMENT 1
  MAXVALUE 9223372036854775807
  MINVALUE 1
  CACHE 1;

CREATE TABLE IF NOT EXISTS expsso_outbox (
  attempts integer DEFAULT 0 NOT NULL,
  created bigint DEFAULT '0' NOT NULL,
  event character varying(32) DEFAULT ''::character varying NOT NULL,
  event_id character varying(64) DEFAULT ''::character varying NOT NULL,
  hive_id integer DEFAULT 0 NOT NULL,
  id integer DEFAULT nextval('expsso_outbox_id_seq'::text) NOT NULL,
  last_error character varying(255) DEFAULT ''::character varying NOT NULL,
  next_try bigint DEFAULT '0' NOT NULL,
  payload text,
  sent bigint DEFAULT '0' NOT NULL,
  state integer DEFAULT 0 NOT NULL,
  user_id integer DEFAULT 0 NOT NULL
);

CREATE UNIQUE INDEX expsso_outbox_event ON expsso_outbox USING btree ( hive_id, event_id );

CREATE INDEX expsso_outbox_due ON expsso_outbox USING btree ( state, next_try );

ALTER TABLE ONLY expsso_outbox ADD CONSTRAINT expsso_outbox_pkey PRIMARY KEY ( id );

CREATE TABLE IF NOT EXISTS expsso_inbox (
  event character varying(32) DEFAULT ''::character varying NOT NULL,
  event_id character varying(64) DEFAULT ''::character varying NOT NULL,
  received bigint DEFAULT '0' NOT NULL,
  remote_id character varying(100) DEFAULT ''::character varying NOT NULL,
  sender character varying(255) DEFAULT ''::character varying NOT NULL
);

CREATE INDEX expsso_inbox_received ON expsso_inbox USING btree ( received );

ALTER TABLE ONLY expsso_inbox ADD CONSTRAINT expsso_inbox_pkey PRIMARY KEY ( sender, event_id );

CREATE TABLE IF NOT EXISTS expsso_userstate (
  fingerprint character varying(64) DEFAULT ''::character varying NOT NULL,
  updated bigint DEFAULT '0' NOT NULL,
  user_id integer DEFAULT 0 NOT NULL
);

ALTER TABLE ONLY expsso_userstate ADD CONSTRAINT expsso_userstate_pkey PRIMARY KEY ( user_id );

