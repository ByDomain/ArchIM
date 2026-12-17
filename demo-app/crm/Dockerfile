# syntax=docker/dockerfile:1

# The demo's CRM: CRM's image (packages/crm-app/Dockerfile, built first as archim-crm-app) with the demo's sales
# pipeline (pipeline.php), the customer's part that CRM's image ships none of, and its container compiled again with
# it. Built from the root of the repository, by demo-app/compose.yaml.

FROM archim-crm-app

COPY --chown=www-data:www-data demo-app/crm/pipeline.php /app/config/packages/demo-pipeline.php
RUN APP_SECRET=build DATABASE_URL=pgsql://build@localhost/build AMQP_DSN=amqp://localhost bin/console cache:clear
