<?php

declare(strict_types=1);

namespace ArchIM\SecuritySymfonyBundle\Ecotone;

use ArchIM\Messaging\MessageHeaders;
use Assert\Assertion;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Ecotone\Messaging\Attribute\Asynchronous;
use Ecotone\Messaging\Attribute\Deduplicated;
use Ecotone\Modelling\Attribute\Distributed;
use Ecotone\Modelling\Attribute\EventHandler;

/**
 * The kernel's own projection of Access's public events (ADR 0017, ADR 0027): the accounts, the roles they hold and where, and
 * the permissions of each role, from which `Users` gives the caller of a module's API. One per kernel, whatever modules
 * it runs; Access may be another deployment, so the events come over the Distributed Bus, are deduplicated by their
 * public id and handled on `security.access_events`.
 *
 * Events of one account or one role may arrive out of order (a retry, a re-publication reading streams one after
 * another), so each fact keeps the version of the event that set it and changes only for a later one: an account's
 * status and its party each, every grant on its own key (a revocation is kept as a grant no longer held), and a role's
 * permissions (a removal is kept as a role holding none). Whatever the order, the projection ends as Access's state.
 */
final readonly class AccessEvents
{
    public const string ACCOUNTS = 'security_accounts';

    public const string GRANTS = 'security_grants';

    public const string ROLES = 'security_roles';

    public const string ACCOUNT_REGISTERED = 'public.access.account_registered';

    public const string ACCOUNT_ACTIVATED = 'public.access.account_activated';

    public const string ACCOUNT_SUSPENDED = 'public.access.account_suspended';

    public const string ACCOUNT_LINKED_TO_PARTY = 'public.access.account_linked_to_party';

    public const string ROLE_GRANTED = 'public.access.role_granted';

    public const string ROLE_REVOKED = 'public.access.role_revoked';

    public const string ROLE_DEFINED = 'public.access.role_defined';

    public const string ROLE_PERMISSIONS_CHANGED = 'public.access.role_permissions_changed';

    public const string ROLE_REMOVED = 'public.access.role_removed';

    public function __construct(private Connection $connection) {}

    /** @return list<string> the tables, created by the bundle's migration */
    public static function schemaSql(): array
    {
        return [
            'CREATE TABLE ' . self::ACCOUNTS . ' (
                account_id UUID PRIMARY KEY,
                status TEXT,
                status_version INTEGER NOT NULL DEFAULT 0,
                party_id UUID,
                party_version INTEGER NOT NULL DEFAULT 0
            )',
            'CREATE TABLE ' . self::GRANTS . " (
                account_id UUID NOT NULL,
                role TEXT NOT NULL,
                resource_kind TEXT NOT NULL DEFAULT '',
                resource_id TEXT NOT NULL DEFAULT '',
                held BOOLEAN NOT NULL,
                version INTEGER NOT NULL,
                PRIMARY KEY (account_id, role, resource_kind, resource_id)
            )",
            'CREATE TABLE ' . self::ROLES . ' (
                role TEXT PRIMARY KEY,
                permissions JSONB NOT NULL,
                version INTEGER NOT NULL
            )',
        ];
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'security.access.account_registered')]
    #[Asynchronous(SecurityContext::ACCESS_EVENTS)]
    #[EventHandler(listenTo: self::ACCOUNT_REGISTERED, endpointId: 'security.access.account_registered')]
    public function whenAccountRegistered(array $payload): void
    {
        Assertion::string($payload['status'] ?? null, 'An account registered has its status');
        Assertion::nullOrString($payload['party'] ?? null, 'The party of an account registered is its id or null');
        $this->status($payload, $payload['status']);
        $this->party($payload, $payload['party'] ?? null);
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'security.access.account_activated')]
    #[Asynchronous(SecurityContext::ACCESS_EVENTS)]
    #[EventHandler(listenTo: self::ACCOUNT_ACTIVATED, endpointId: 'security.access.account_activated')]
    public function whenAccountActivated(array $payload): void
    {
        $this->status($payload, 'active');
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'security.access.account_suspended')]
    #[Asynchronous(SecurityContext::ACCESS_EVENTS)]
    #[EventHandler(listenTo: self::ACCOUNT_SUSPENDED, endpointId: 'security.access.account_suspended')]
    public function whenAccountSuspended(array $payload): void
    {
        $this->status($payload, 'suspended');
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'security.access.account_linked_to_party')]
    #[Asynchronous(SecurityContext::ACCESS_EVENTS)]
    #[EventHandler(listenTo: self::ACCOUNT_LINKED_TO_PARTY, endpointId: 'security.access.account_linked_to_party')]
    public function whenAccountLinkedToParty(array $payload): void
    {
        Assertion::string($payload['party'] ?? null, 'An account linked to a party names it');
        $this->party($payload, $payload['party']);
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'security.access.role_granted')]
    #[Asynchronous(SecurityContext::ACCESS_EVENTS)]
    #[EventHandler(listenTo: self::ROLE_GRANTED, endpointId: 'security.access.role_granted')]
    public function whenRoleGranted(array $payload): void
    {
        $this->grant($payload, true);
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'security.access.role_revoked')]
    #[Asynchronous(SecurityContext::ACCESS_EVENTS)]
    #[EventHandler(listenTo: self::ROLE_REVOKED, endpointId: 'security.access.role_revoked')]
    public function whenRoleRevoked(array $payload): void
    {
        $this->grant($payload, false);
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'security.access.role_defined')]
    #[Asynchronous(SecurityContext::ACCESS_EVENTS)]
    #[EventHandler(listenTo: self::ROLE_DEFINED, endpointId: 'security.access.role_defined')]
    public function whenRoleDefined(array $payload): void
    {
        $this->role($payload, self::permissions($payload));
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'security.access.role_permissions_changed')]
    #[Asynchronous(SecurityContext::ACCESS_EVENTS)]
    #[EventHandler(listenTo: self::ROLE_PERMISSIONS_CHANGED, endpointId: 'security.access.role_permissions_changed')]
    public function whenRolePermissionsChanged(array $payload): void
    {
        $this->role($payload, self::permissions($payload));
    }

    /** @param array<string, mixed> $payload */
    #[Distributed]
    #[Deduplicated(MessageHeaders::PUBLIC_EVENT_ID, trackingName: 'security.access.role_removed')]
    #[Asynchronous(SecurityContext::ACCESS_EVENTS)]
    #[EventHandler(listenTo: self::ROLE_REMOVED, endpointId: 'security.access.role_removed')]
    public function whenRoleRemoved(array $payload): void
    {
        $this->role($payload, []);
    }

    /** @param array<string, mixed> $payload */
    private function status(array $payload, string $status): void
    {
        $this->connection->executeStatement(
            'INSERT INTO ' . self::ACCOUNTS . ' (account_id, status, status_version) VALUES (:account, :status, :version)
             ON CONFLICT (account_id) DO UPDATE SET status = excluded.status, status_version = excluded.status_version
             WHERE ' . self::ACCOUNTS . '.status_version < excluded.status_version',
            ['account' => self::id($payload), 'status' => $status, 'version' => self::version($payload)],
        );
    }

    /** @param array<string, mixed> $payload */
    private function party(array $payload, ?string $party): void
    {
        $this->connection->executeStatement(
            'INSERT INTO ' . self::ACCOUNTS . ' (account_id, party_id, party_version) VALUES (:account, :party, :version)
             ON CONFLICT (account_id) DO UPDATE SET party_id = excluded.party_id, party_version = excluded.party_version
             WHERE ' . self::ACCOUNTS . '.party_version < excluded.party_version',
            ['account' => self::id($payload), 'party' => $party, 'version' => self::version($payload)],
        );
    }

    /** @param array<string, mixed> $payload */
    private function grant(array $payload, bool $held): void
    {
        Assertion::string($payload['role'] ?? null, 'A grant names its role');
        $resource = $payload['resource'] ?? null;
        Assertion::nullOrIsArray($resource, 'The resource of a grant is an object or null');
        Assertion::true($resource === null || (\is_string($resource['kind'] ?? null) && \is_string($resource['id'] ?? null)), 'The resource of a grant has its kind and id');
        $this->connection->executeStatement(
            'INSERT INTO ' . self::GRANTS . ' (account_id, role, resource_kind, resource_id, held, version) VALUES (:account, :role, :kind, :id, :held, :version)
             ON CONFLICT (account_id, role, resource_kind, resource_id) DO UPDATE SET held = excluded.held, version = excluded.version
             WHERE ' . self::GRANTS . '.version < excluded.version',
            [
                'account' => self::id($payload),
                'role' => $payload['role'],
                'kind' => $resource['kind'] ?? '',
                'id' => $resource['id'] ?? '',
                'held' => $held,
                'version' => self::version($payload),
            ],
            ['held' => ParameterType::BOOLEAN],
        );
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string> $permissions
     */
    private function role(array $payload, array $permissions): void
    {
        $this->connection->executeStatement(
            'INSERT INTO ' . self::ROLES . ' (role, permissions, version) VALUES (:role, :permissions, :version)
             ON CONFLICT (role) DO UPDATE SET permissions = excluded.permissions, version = excluded.version
             WHERE ' . self::ROLES . '.version < excluded.version',
            ['role' => self::id($payload), 'permissions' => json_encode($permissions, \JSON_THROW_ON_ERROR), 'version' => self::version($payload)],
        );
    }

    /**
     * @param array<string, mixed> $payload
     *
     * @return list<string>
     */
    private static function permissions(array $payload): array
    {
        $permissions = $payload['permissions'] ?? null;
        Assertion::true(\is_array($permissions) && array_is_list($permissions), 'A role holds a list of permissions');
        Assertion::allString($permissions, 'A role holds permissions by name');

        return $permissions;
    }

    /** @param array<string, mixed> $payload */
    private static function id(array $payload): string
    {
        Assertion::string($payload['id'] ?? null, 'A public event of Access names its account or role');

        return $payload['id'];
    }

    /** @param array<string, mixed> $payload */
    private static function version(array $payload): int
    {
        Assertion::integer($payload['version'] ?? null, 'A public event of Access has its version');

        return $payload['version'];
    }
}
