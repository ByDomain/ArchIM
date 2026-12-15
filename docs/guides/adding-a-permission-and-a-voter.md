# Adding a permission and a voter

What a caller may do in a module is a permission the module defines and Access grants
([ADR 0017](../adr/0017-access-module.md)): the module names its permissions in a catalogue, Access keeps the roles
holding them and the accounts holding the roles, and the module checks a permission on each operation of its HTTP API
from its own projection of Access's public events. The rules are in the
[identity and access card](../knowledge-base/target-model/contexts/identity-and-access.md) and the
[module conventions](../knowledge-base/engineering/module-conventions.md#security); this guide is how a module's
bundle adds a permission, and a rule of its own on top of one.

## A permission

A permission is named `<module>.<action>` (`ordering.view`, `party.personal_data`): the module's name as Access
names modules, a dot, and an action in lower case words joined by `_`. `CataloguedPermission` refuses any other
name.

1. Add it to the module's catalogue, `<Module>Permissions` in the bundle's `Security/`, a `PermissionCatalogue`:
   a constant of the name, documented with what it allows, and an entry in `permissions()`:

   ```php
   /** Place orders, add and remove their lines, confirm and cancel them. */
   public const string ORDER = 'ordering.order';

   public function permissions(): array
   {
       return [
           new CataloguedPermission(self::VIEW, 'Read and find orders', ['viewer', 'editor', 'administrator']),
           new CataloguedPermission(self::ORDER, 'Place orders, add and remove their lines, confirm and cancel them', ['editor', 'administrator']),
       ];
   }
   ```

   - The description is what Access shows of it.
   - The default roles are the shipped ones (`viewer`, `editor`, `administrator`) holding it unless a deployment
     changes them. Name `administrator` on every permission: the shipped `administrator` grants every role only while
     every catalogue names it, so a permission without it leaves the administrator unable to grant a role holding it.
   - The kinds of resource, when a grant of it may be scoped to one resource (Party's `party`, its id), are the
     fourth argument; without them, it is held everywhere or not at all.
2. Check it on the operations it allows, with `#[IsGranted]` on the controller's method:

   ```php
   #[IsGranted(OrderingPermissions::ORDER)]
   public function confirm(string $orderId): Response
   ```

   A permission scoped to a resource takes the resource as its subject, a `SecuredResource` of the kind and the id,
   made from the request by a static method of the catalogue (`PartyPermissions::ofPath(...)`, `ofQuery(...)`). The
   kernel's `PermissionVoter` then allows a caller holding it everywhere or on that resource; any other subject is
   denied.
3. Say so where a client reads it: the operation's description in the module's OpenAPI definition, the list of
   permissions at the top of it, the bundle's README and the module's card.
4. Test it:
   - `<Module>PermissionsTest`: the catalogue's permissions with their default roles and kinds of resource;
   - `authorisation.feature`: a row of the outline "Every operation needs its own permission" for each operation the
     permission allows, the caller holding every other permission and answered `403`; and the scenarios of the roles
     that hold it, letting them in;
   - a mutation: take the `#[IsGranted]` away, or check another permission, and watch the row go red.

The next deployment of the module sends the catalogue to Access (`archim:security:publish-catalogues`, a step of every
deployment); Access applies it in the order of the deployments' moments. A permission new to the catalogue joins its
default roles there; a permission no longer in it leaves every role holding it, so renaming one is removing the old
name and adding the new: the shipped roles get the new name by its default roles, the roles a deployment defined
only once someone puts it in them.

## A voter

A permission says what a caller may do anywhere or on one resource. A rule that follows from the module's data (an
order only its orderer cancels, a party under a legal hold nobody changes) is a voter of the module's own. No module
has one yet; the example below is such a rule for Ordering, invented to show how one is added, not one Ordering
has.

The kernel decides with the `unanimous` strategy: every voter that takes part must allow. A module's voter therefore
only takes away what the permission gave: it cannot let in a caller `PermissionVoter` refuses, and it never needs to
check the permission itself.

```php
namespace ArchIM\OrderingSymfonyBundle\Security;

use ArchIM\SecuritySymfonyBundle\User\Caller;
use ArchIM\SecuritySymfonyBundle\User\SecuredResource;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;
use Symfony\Component\Security\Core\Authorization\Voter\Vote;
use Symfony\Component\Security\Core\Authorization\Voter\Voter;

/**
 * An order is cancelled by the party that placed it only: the permission lets a caller cancel orders, its party
 * decides which.
 *
 * @extends Voter<string, SecuredResource>
 */
final class OrdererCancels extends Voter
{
    public function __construct(private readonly Orderers $orderers) {}

    protected function supports(string $attribute, mixed $subject): bool
    {
        return $attribute === OrderingPermissions::ORDER && $subject instanceof SecuredResource && $subject->kind === 'order';
    }

    protected function voteOnAttribute(string $attribute, mixed $subject, TokenInterface $token, ?Vote $vote = null): bool
    {
        $caller = $token->getUser();
        if (!$caller instanceof Caller || $caller->party === null) {
            $vote?->addReason('The caller acts for no party');

            return false;
        }
        $placed = $this->orderers->placed($caller->party, $subject->id);
        if (!$placed) {
            $vote?->addReason('The caller\'s party did not place the order');
        }

        return $placed;
    }
}
```

- The subject is a `SecuredResource`, so that `PermissionVoter`, which denies any other subject, still decides the
  permission. A voter that supports a permission with no subject would take part in every check of it.
- The data comes from the module itself, its read model or a projection of another module's public events, through
  a gateway (here an invented `Orderers`), never from another module's API inside the check.
- The caller is the kernel's `Caller`: its account, the party it acts for (`party`, none for an account linked to
  none) and the permissions it holds.
- `supports()` answers for what the voter decides only; for everything else it abstains, and the other voters decide.

Register it in the bundle's `loadExtension()`, since the bundle's services are autowired but not autoconfigured:

```php
$services->set(OrdererCancels::class)->tag('security.voter');
```

Then the controller passes the resource, made from the route's arguments by a static method of the catalogue, as
Party's `PartyPermissions::ofPath()` makes a party:

```php
#[IsGranted(OrderingPermissions::ORDER, subject: OrderingPermissions::ofPath(...))]
```

Test the
voter on its own (allowed, refused with its reason, abstaining for any other attribute and subject), in the bundle's
container test (tagged as a voter), and in a Behat scenario that refuses a caller holding the permission. Then say it
where the permission is described: the operation in the OpenAPI definition and the module's card.
