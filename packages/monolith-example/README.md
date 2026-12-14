# monolith-example

[ArchIM](https://github.com/ByDomain/ArchIM) deployed as a monolith: an example of a deployment
([ADR 0028](../../docs/adr/0028-examples-of-deployments.md)), tests only, never published.

One Symfony kernel, `MonolithKernel`, installs the bundles of Party, Product and Product attribution as an application
would:

- one service name, `monolith`, none of the modules' own; `module_addresses` reaches each of them at it over the
  Distributed Bus;
- one database and one broker, with the runtime's outbox and the security bundle's projection of Access shared by
  the modules;
- one firewall per module's API (`/party/v1`, `/product/v1`, `/product-attribution/v1`), each with that module's
  audience.

Its Behat scenarios (`features/`) use the modules as an installation is used: their HTTP APIs, a command another
deployment sends Party over the Distributed Bus, and the re-publication of Party's and Product's history to Product
attribution deployed after them (`archim:republish`). Nothing reaches another module but through the broker: a scenario
advances by running the kernel's processes (the outbox forwarders, the Distributed Bus consumer, Product attribution's
channels) until nothing waits.

## Running

From the repository's root, with PostgreSQL and RabbitMQ of `compose.yaml` (`docker compose up -d postgres rabbitmq`):

```
bin/behat -c packages/monolith-example/behat.dist.php --strict
```

The database is `archim_monolith_behat` next to the one of `DATABASE_DSN`, or `BEHAT_DATABASE_DSN`; the broker is
`AMQP_DSN`, by default the one of the integration tests.
