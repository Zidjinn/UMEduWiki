-- MySQL, identique aux tables d'origine. À lancer seulement sur un wiki vide.
CREATE TABLE IF NOT EXISTS /*_*/tw_groups (tw_grp_id int NOT NULL AUTO_INCREMENT PRIMARY KEY, tw_grp_name varchar(255) NOT NULL, KEY tw_grp_name (tw_grp_name)) /*$wgDBTableOptions*/;
CREATE TABLE IF NOT EXISTS /*_*/tw_namespaces (tw_ns_id int NOT NULL AUTO_INCREMENT PRIMARY KEY, tw_ns_number int NOT NULL, tw_ns_name blob NOT NULL) /*$wgDBTableOptions*/;
CREATE TABLE IF NOT EXISTS /*_*/tw_privileges (tw_priv_id int NOT NULL AUTO_INCREMENT PRIMARY KEY, tw_ns_number int NOT NULL, tw_privilege varbinary(32) NOT NULL, tw_priv_group varbinary(255) NOT NULL, UNIQUE KEY tw_ns_priv_group (tw_ns_number,tw_privilege,tw_priv_group)) /*$wgDBTableOptions*/;
