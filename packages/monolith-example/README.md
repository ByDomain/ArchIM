# monolith-example

[ArchIM](https://github.com/ByDomain/ArchIM) deployed as a monolith: an example of a deployment
([ADR 0028](../../docs/adr/0028-examples-of-deployments.md)), tests only, never published.

One Symfony kernel, `MonolithKernel`, installs the bundles of Party, Product, Product attribution and CRM as an
application would:

- one service name, `monolith`, none of the modules' own; `module_addresses` reaches each of them at it over the
  Distributed Bus;
- one database and one broker, with the runtime's outbox and the security bundle's projection of Access shared by
  the modules;
- one firewall per module's API (`/party/v1`, `/product/v1`, `/product-attribution/v1`, `/crm/v1`), each with that
  module's audience;
- CRM's sales pipeline written in its configuration (`archim_crm.pipeline`).

Its Behat scenarios (`features/`) use the modules as an installation is used: their HTTP APIs, a command another
deployment sends Party over the Distributed Bus, the re-publication of Party's and Product's history to Product
attribution deployed after them (`archim:republish`), and a lead CRM converts into a person Party registers, made a
client once its opportunity is won, then erased in Party and so in CRM, each with its own keys. Nothing reaches another
module but through the broker: a scenario advances by running the kernel's processes (the outbox forwarders, the
Distributed Bus consumer, Product attribution's and CRM's channels, Party's answers) until nothing waits.

## Running

From the repository's root, with PostgreSQL and RabbitMQ of `compose.yaml` (`docker compose up -d postgres rabbitmq`):

```
bin/behat -c packages/monolith-example/behat.dist.php --strict
```

The database is `archim_monolith_behat` next to the one of `DATABASE_DSN`, or `BEHAT_DATABASE_DSN`; the broker is
`AMQP_DSN`, by default the one of the integration tests.
