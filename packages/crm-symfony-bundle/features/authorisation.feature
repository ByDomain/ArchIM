Feature: Who may use CRM's API
  Every request carries an access token; what its caller may do comes from its account in Access, as CRM knows it from
  Access's public events. Every permission of CRM is held everywhere: a viewer reads interactions, timelines,
  consents, opportunities, the forecast and leads; an editor records, amends and retracts interactions and gives and
  withdraws consents; selling works leads and opportunities; erasing a lead's personal data is a permission of its own.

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

  Scenario: A seller captures leads and opens opportunities, and erases no lead's personal data
    Given "ewa" is an active account
    And "ewa" holds "crm.view, crm.sell"
    And I am "ewa"
    When I send a "PUT" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001" with body:
      """
      {"prospect": {"kind": "person", "firstName": "Anna", "lastName": "Nowak"}}
      """
    Then the response status is 201
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001" with body:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "proposal", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    Then the response status is 201
    When I send a "DELETE" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/personal-data"
    Then the response is a 403 "about:blank" problem
    Given "anna" is an active account
    And "anna" holds "crm.erase"
    And I am "anna"
    When I send a "DELETE" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/personal-data"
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
      | GET    | /crm/v1/opportunities                                                     | crm.edit, crm.sell, crm.erase  |
      | GET    | /crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001                | crm.edit, crm.sell, crm.erase  |
      | GET    | /crm/v1/forecast?from=2027-03-01&until=2027-03-31                         | crm.edit, crm.sell, crm.erase  |
      | GET    | /crm/v1/forecast-accuracy?from=2027-03-01&until=2027-03-31                | crm.edit, crm.sell, crm.erase  |
      | GET    | /crm/v1/leads                                                             | crm.edit, crm.sell, crm.erase  |
      | GET    | /crm/v1/leads/1ead0000-0000-4000-8000-000000000001                        | crm.edit, crm.sell, crm.erase  |
      | PUT    | /crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001                | crm.view, crm.edit, crm.erase  |
      | PUT    | /crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001/won            | crm.view, crm.edit, crm.erase  |
      | PUT    | /crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001/lost           | crm.view, crm.edit, crm.erase  |
      | PUT    | /crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001/interactions/c0ffee00-0000-4000-8000-000000000001 | crm.view, crm.edit, crm.erase |
      | PUT    | /crm/v1/leads/1ead0000-0000-4000-8000-000000000001                        | crm.view, crm.edit, crm.erase  |
      | PUT    | /crm/v1/leads/1ead0000-0000-4000-8000-000000000001/qualification          | crm.view, crm.edit, crm.erase  |
      | PUT    | /crm/v1/leads/1ead0000-0000-4000-8000-000000000001/disqualification       | crm.view, crm.edit, crm.erase  |
      | POST   | /crm/v1/leads/1ead0000-0000-4000-8000-000000000001/conversion             | crm.view, crm.edit, crm.erase  |
      | DELETE | /crm/v1/leads/1ead0000-0000-4000-8000-000000000001/personal-data          | crm.view, crm.edit, crm.sell   |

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
      | GET    | /crm/v1/opportunities                                                     |
      | PUT    | /crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001                |
      | GET    | /crm/v1/forecast?from=2027-03-01&until=2027-03-31                         |
      | GET    | /crm/v1/leads                                                             |
      | POST   | /crm/v1/leads/1ead0000-0000-4000-8000-000000000001/conversion             |
      | DELETE | /crm/v1/leads/1ead0000-0000-4000-8000-000000000001/personal-data          |
