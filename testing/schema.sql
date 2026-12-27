-- Minimal subset of the BILLmanager 6 database used by the HiTechCloud modules (column names from
-- https://www.ispsystem.com/docs/b6c/developer-section/database-structure). For the protocol simulation only.
CREATE TABLE itemtype (id INTEGER PRIMARY KEY, intname VARCHAR(64));
CREATE TABLE pricelist (id INTEGER PRIMARY KEY, name VARCHAR(255), intname VARCHAR(255), itemtype INTEGER);
CREATE TABLE pricelistparam (id INTEGER PRIMARY KEY, pricelist INTEGER, intname VARCHAR(64), value TEXT);
CREATE TABLE item (id INTEGER PRIMARY KEY, pricelist INTEGER, lastpricelist INTEGER NULL, account INTEGER, period INTEGER,
  processingmodule INTEGER, status INTEGER, expiredate DATE NULL);
CREATE TABLE itemparam (id INTEGER PRIMARY KEY, item INTEGER, intname VARCHAR(64), value TEXT);
CREATE TABLE service_profile (id INTEGER PRIMARY KEY, profiletype INTEGER, name VARCHAR(255), account INTEGER);
CREATE TABLE service_profileparam (id INTEGER PRIMARY KEY, service_profile INTEGER, intname VARCHAR(64), value TEXT);
CREATE TABLE service_profile2item (id INTEGER PRIMARY KEY, service_profile INTEGER, item INTEGER, type VARCHAR(32));
CREATE TABLE service_profile2processingmodule (id INTEGER PRIMARY KEY, service_profile INTEGER, processingmodule INTEGER, type VARCHAR(32),
  externalid VARCHAR(255), externalpassword VARCHAR(255));
CREATE TABLE country (id INTEGER PRIMARY KEY, name VARCHAR(255), iso2 VARCHAR(2));
CREATE TABLE runningoperation (id INTEGER PRIMARY KEY, item INTEGER, trycount INTEGER);
