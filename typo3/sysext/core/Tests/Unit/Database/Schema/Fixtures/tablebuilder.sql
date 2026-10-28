#
# Table structure for TableBuilder test
# This table is formatted in different styles by intention!
#
CREATE TABLE aTestTable (
	-- AUTO_INCREMENT + DEFAULT '0' is invalid, combination is here to check
	-- that the tablebuilder ignores the default value in this combination.
  uid INT(11) DEFAULT '0' NOT NULL AUTO_INCREMENT,
  pid INT(11) DEFAULT '0' NOT NULL,
	tstamp int(11) unsigned DEFAULT '0' NOT NULL,
	sorting int(11) unsigned DEFAULT 0 NOT NULL,
	deleted tinyint(1) unsigned DEFAULT '0' NOT NULL,
	title varchar(255) DEFAULT '' NOT NULL,
	`TSconfig` text,
	no_cache int(10) unsigned DEFAULT '0' NOT NULL,
	fixed_title char(200) DEFAULT '' NOT NULL,
	flexible_binary varbinary(200) DEFAULT '' NOT NULL,
	fixed_binary binary(200) DEFAULT '' NOT NULL,
	uuid_one UUID DEFAULT 'c6e9c385-d15b-4ae1-9302-931c78f1a458' NOT NULL,
	uuid_two UUID,
	charset_collate varchar(32) DEFAULT '' NOT NULL CHARACTER SET ascii COLLATE ascii_bin,
	collate_only varchar(32) DEFAULT '' NOT NULL COLLATE utf8mb4_bin,
	charset_only varchar(32) DEFAULT '' NOT NULL CHARACTER SET ascii,
	unsigned_decimal decimal(10,2) unsigned DEFAULT '0.00' NOT NULL,
	signed_decimal decimal(10,2) DEFAULT '0.00' NOT NULL,
	unsigned_double double unsigned DEFAULT '0' NOT NULL,
	PRIMARY KEY (uid),
  UNIQUE `parent` (pid,`deleted`,sorting),
	KEY noCache (`no_cache`),
	KEY substring (TSconfig(80)),
	FOREIGN KEY fk_overlay (uid) REFERENCES any_foreign_table(pid)
) ENGINE = MyISAM DEFAULT CHARACTER SET latin1 COLLATE latin1_german_cs ROW_FORMAT DYNAMIC AUTO_INCREMENT=1;
