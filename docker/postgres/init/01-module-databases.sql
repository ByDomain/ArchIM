-- One database per module: no module reads another module's tables (ADR 0001, ADR 0003).
CREATE DATABASE archim_access OWNER archim;
CREATE DATABASE archim_catalog OWNER archim;
CREATE DATABASE archim_crm OWNER archim;
CREATE DATABASE archim_ordering OWNER archim;
CREATE DATABASE archim_party OWNER archim;
CREATE DATABASE archim_product OWNER archim;
CREATE DATABASE archim_product_attribution OWNER archim;
CREATE DATABASE archim_test OWNER archim;
