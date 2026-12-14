# syntax=docker/dockerfile:1

# The image of the smoke test: CRM's image (packages/crm-app/Dockerfile, built first as archim-crm-app) with the
# pipeline of the smoke test (pipeline.php), the customer's part that CRM's image ships none of, and its container
# compiled again with it. Built from the root of the repository, by tests/smoke/compose.yaml.

FROM archim-crm-app

COPY --chown=www-data:www-data packages/crm-app/tests/smoke/pipeline.php /app/config/packages/smoke-pipeline.php
RUN APP_SECRET=build DATABASE_URL=pgsql://build@localhost/build AMQP_DSN=amqp://localhost bin/console cache:clear
