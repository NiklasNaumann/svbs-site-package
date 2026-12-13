CREATE TABLE tx_svbadschwartau_ticker_message (
    uid int unsigned NOT NULL auto_increment,
    pid int unsigned DEFAULT 0 NOT NULL,
    tstamp int unsigned DEFAULT 0 NOT NULL,
    crdate int unsigned DEFAULT 0 NOT NULL,
    deleted smallint unsigned DEFAULT 0 NOT NULL,
    hidden smallint unsigned DEFAULT 0 NOT NULL,
    sorting int unsigned DEFAULT 0 NOT NULL,
    message text NOT NULL,
    categories text DEFAULT NULL,

    PRIMARY KEY (uid),
    KEY storage_messages (pid, hidden, crdate)
);

CREATE TABLE tx_svbadschwartau_image_source (
    parent_uid int unsigned DEFAULT 0 NOT NULL,
    sorting int unsigned DEFAULT 0 NOT NULL,
    folder text DEFAULT NULL,
    link_target text DEFAULT NULL,
    KEY parent_sorting (parent_uid, sorting)
);

CREATE TABLE tt_content (
    tx_svbs_ticker_categories text DEFAULT NULL,
    tx_svbs_image_sources int unsigned DEFAULT 0 NOT NULL
);
