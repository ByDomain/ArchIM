Feature: Who may use CRM's API
  Every request carries an access token; what its caller may do comes from its account in Access, as CRM knows it from
  Access's public events. Every permission of CRM is held everywhere: a viewer reads interactions, timelines and
  consents; an editor records, amends and retracts interactions and gives and withdraws consents.

  Background:
    Given Party registered the organisation "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" named "ACME"
    And Party registered the person "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d"
    And the interaction "c0ffee00-0000-4000-8000-000000000001" is recorded with:
      """
      {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Oferta"}
      """

  Scenario: A request without an access token is unauthenticated
    Given I send requests without an access token
    When I send a "GET" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the response is a 401 "about:blank" problem
    And the response header "WWW-Authenticate" is "Bearer"

  Scenario: An access token that cannot be validated is refused
    Given I send requests with a forged access token
    When I send a "GET" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the access token is refused as invalid

  Scenario: An account CRM does not know yet is told so, and let in once Access told it of it
    Given I am "jan"
    When I send a "GET" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the response is a 403 "account-not-known" problem
    Given "jan" is an active account
    And "jan" holds "crm.view"
    When I send a "GET" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the response status is 200

  Scenario: A suspended account holds nothing
    Given "jan" is an active account
    And "jan" holds "crm.view"
    And "jan" is suspended
    And I am "jan"
    When I send a "GET" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the response is a 403 "about:blank" problem

  Scenario: A viewer reads interactions, timelines and consents, and changes nothing
    Given "jan" is an active account
    And "jan" holds "crm.view"
    And I am "jan"
    When I send a "GET" request to "/crm/v1/parties/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/timeline"
    Then the response status is 200
    When I send a "GET" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d"
    Then the response status is 200
    When I send a "GET" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email"
    Then the response status is 200
    When I send a "DELETE" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the response is a 403 "about:blank" problem
    And CRM recorded 1 events for the interaction "c0ffee00-0000-4000-8000-000000000001"

  Scenario: An editor records interactions and gives consents
    Given "ola" is an active account
    And "ola" holds "crm.view, crm.edit"
    And I am "ola"
    When I send a "PUT" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000002" with body:
      """
      {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "email", "occurredAt": "2026-11-30T15:00:00+00:00", "subject": "Wycena"}
      """
    Then the response status is 201
    When I send a "PUT" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email" with body:
      """
      {"legalBasis": "consent", "source": {"kind": "web-form"}}
      """
    Then the response status is 204
    When I send a "DELETE" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email"
    Then the response status is 204

  Scenario Outline: Every operation needs its own permission: <method> <path>
    Given "jan" is an active account
    And "jan" holds "<every other permission>"
    And I am "jan"
    When I send a "<method>" request to "<path>"
    Then the response is a 403 "about:blank" problem

    Examples:
      | method | path                                                                      | every other permission         |
      | GET    | /crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001                 | crm.edit, crm.sell, crm.erase  |
      | GET    | /crm/v1/parties/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/timeline             | crm.edit, crm.sell, crm.erase  |
      | GET    | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d                     | crm.edit, crm.sell, crm.erase  |
      | GET    | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email    | crm.edit, crm.sell, crm.erase  |
      | PUT    | /crm/v1/interactions/c0ffee00-0000-4000-8000-000000000002                 | crm.view, crm.sell, crm.erase  |
      | DELETE | /crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001                 | crm.view, crm.sell, crm.erase  |
      | PUT    | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email    | crm.view, crm.sell, crm.erase  |
      | DELETE | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email    | crm.view, crm.sell, crm.erase  |

  Scenario Outline: Every operation without an access token is unauthenticated: <method> <path>
    Given I send requests without an access token
    When I send a "<method>" request to "<path>"
    Then the response is a 401 "about:blank" problem

    Examples:
      | method | path                                                                      |
      | GET    | /crm/v1/parties/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/timeline             |
      | GET    | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d                     |
      | GET    | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email    |
      | PUT    | /crm/v1/interactions/c0ffee00-0000-4000-8000-000000000002                 |
      | DELETE | /crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001                 |
      | PUT    | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email    |
      | DELETE | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email    |
