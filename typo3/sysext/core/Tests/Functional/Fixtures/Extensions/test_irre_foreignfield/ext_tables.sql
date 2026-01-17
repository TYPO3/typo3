CREATE TABLE tx_testirreforeignfield_hotel
(
  parentidentifier tinytext NOT NULL,
  title tinytext NOT NULL,
);

CREATE TABLE tx_testirreforeignfield_offer
(
  parentidentifier tinytext NOT NULL,
  title tinytext NOT NULL,
);

CREATE TABLE tx_testirreforeignfield_price
(
  matchfield varchar(20) DEFAULT NULL,
  parentidentifier tinytext NOT NULL,
  title tinytext NOT NULL,
);
