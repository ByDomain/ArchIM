Feature: Opportunities
  A sale in progress with a party, under ids clients choose, through the stages of the deployment's pipeline: the
  first PUT opens it, every later one moves it to the stage sent and revises its plan to the one sent; whom it is
  with and its title never change. It is won for a value, which makes its party a client in Party, or lost for a reason.

  Background:
    Given Party registered the organisation "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" named "ACME"
    And Party registered the person "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d"

  Scenario: An opportunity is opened at a stage of the pipeline, with the stage's probability
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001" with body:
      """
      {
        "party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b",
        "title": "Długopisy dla działu sprzedaży",
        "stage": "proposal",
        "plan": {"expectedValue": {"amount": "12000.00", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31", "nextStep": {"description": "Wysłać ofertę", "dueOn": "2026-12-10"}}
      }
      """
    Then the response status is 201
    And the response header "Location" is "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001"
    And the response body is:
      """
      {
        "opportunityId": "0bb1e0a0-0000-4000-8000-000000000001",
        "party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b",
        "title": "Długopisy dla działu sprzedaży",
        "stage": "proposal",
        "probability": 50,
        "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31", "nextStep": {"description": "Wysłać ofertę", "dueOn": "2026-12-10"}},
        "status": "open",
        "actualValue": null,
        "lossReason": null,
        "interactions": [],
        "clientRole": null,
        "clientRoleRefusal": null
      }
      """
    When I send a "GET" request to "/crm/v1/opportunities?party=3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response field "opportunities" has 1 items
    And the response field "opportunities.0.opportunityId" is the text "0bb1e0a0-0000-4000-8000-000000000001"

  Scenario: A later PUT moves it and revises its plan, each only when it differs
    Given the opportunity "0bb1e0a0-0000-4000-8000-000000000001" is opened with:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "proposal", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001" with body:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "negotiation", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    Then the response status is 200
    And the response field "stage" is the text "negotiation"
    And the response field "probability" is "80"
    And CRM recorded 2 events for the opportunity "0bb1e0a0-0000-4000-8000-000000000001"
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001" with body:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "negotiation", "plan": {"expectedValue": {"amount": "15000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-04-30", "nextStep": {"description": "Negocjacje cenowe", "dueOn": "2026-12-15"}}}
      """
    Then the response field "plan" is:
      """
      {"expectedValue": {"amount": "15000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-04-30", "nextStep": {"description": "Negocjacje cenowe", "dueOn": "2026-12-15"}}
      """
    And CRM recorded 3 events for the opportunity "0bb1e0a0-0000-4000-8000-000000000001"
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001" with body:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "negotiation", "plan": {"expectedValue": {"amount": "15000.00", "currencyCode": "PLN"}, "expectedCloseOn": "2027-04-30", "nextStep": {"description": "Negocjacje cenowe", "dueOn": "2026-12-15"}}}
      """
    Then the response status is 200
    And CRM recorded 3 events for the opportunity "0bb1e0a0-0000-4000-8000-000000000001"

  Scenario: Whom an opportunity is with and its title never change
    Given the opportunity "0bb1e0a0-0000-4000-8000-000000000001" is opened with:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "proposal", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001" with body:
      """
      {"party": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "title": "Długopisy", "stage": "proposal", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    Then the response is a 409 "conflict" problem saying "Opportunity 0bb1e0a0-0000-4000-8000-000000000001 is with 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b; whom an opportunity is with never changes"
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001" with body:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Ołówki", "stage": "negotiation", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    Then the response is a 409 "conflict" problem saying:
      """
      Opportunity 0bb1e0a0-0000-4000-8000-000000000001 is titled "Długopisy"; the title of an opportunity never changes
      """
    And CRM recorded 1 events for the opportunity "0bb1e0a0-0000-4000-8000-000000000001"

  Scenario: An opportunity won makes its party a client in Party, and is changed no more
    Given the opportunity "0bb1e0a0-0000-4000-8000-000000000001" is opened with:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "negotiation", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001/won" with body:
      """
      {"actualValue": {"amount": "11500.50", "currencyCode": "PLN"}}
      """
    Then the response status is 204
    And CRM sent Party 1 commands
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001/won" with body:
      """
      {"actualValue": {"amount": "11500.5", "currencyCode": "PLN"}}
      """
    Then the response status is 204
    And CRM sent Party 1 commands
    Given Party answers making the party "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" of the opportunity "0bb1e0a0-0000-4000-8000-000000000001" a client: "role_added"
    When I send a "GET" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001"
    Then the response field "status" is the text "won"
    And the response field "actualValue" is:
      """
      {"amount": "11500.5", "currencyCode": "PLN"}
      """
    And the response field "clientRole" is the text "added"
    When I send a "GET" request to "/crm/v1/opportunities"
    Then the response field "opportunities" has 0 items
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001/lost" with body:
      """
      {"reason": "competitor"}
      """
    Then the response is a 422 "refused" problem saying "Opportunity 0bb1e0a0-0000-4000-8000-000000000001 is closed"
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001" with body:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "negotiation", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    Then the response status is 200
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001" with body:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "proposal", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    Then the response is a 422 "refused" problem saying "Opportunity 0bb1e0a0-0000-4000-8000-000000000001 is closed"

  Scenario: An opportunity lost, for a reason
    Given the opportunity "0bb1e0a0-0000-4000-8000-000000000001" is opened with:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "proposal", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001/lost" with body:
      """
      {"reason": "competitor"}
      """
    Then the response status is 204
    When I send a "GET" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001"
    Then the response field "status" is the text "lost"
    And the response field "lossReason" is the text "competitor"
    And CRM sent Party 0 commands

  Scenario: The interactions with its party are linked to it, others are refused
    Given the opportunity "0bb1e0a0-0000-4000-8000-000000000001" is opened with:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "proposal", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    And the interaction "c0ffee00-0000-4000-8000-000000000001" is recorded with:
      """
      {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Oferta"}
      """
    And the interaction "c0ffee00-0000-4000-8000-000000000002" is recorded with:
      """
      {"about": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Inna sprawa"}
      """
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the response status is 204
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the response status is 204
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001/interactions/c0ffee00-0000-4000-8000-000000000002"
    Then the response is a 422 "refused" problem saying "Interaction c0ffee00-0000-4000-8000-000000000002 is not an interaction with party 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    When I send a "GET" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001"
    Then the response field "interactions" is:
      """
      ["c0ffee00-0000-4000-8000-000000000001"]
      """

  Scenario: Once Party erases the person, the title and the description of the next step are gone
    Given the opportunity "0bb1e0a0-0000-4000-8000-000000000001" is opened with:
      """
      {"party": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "title": "Pióro dla Jana", "stage": "proposal", "plan": {"expectedValue": {"amount": "300", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31", "nextStep": {"description": "Zadzwonić do Jana", "dueOn": "2026-12-10"}}}
      """
    And Party erased the personal data of "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d"
    When I send a "GET" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001"
    Then the response field "title" is "null"
    And the response field "plan.nextStep" is:
      """
      {"description": null, "dueOn": "2026-12-10"}
      """
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001" with body:
      """
      {"party": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "title": "Inny tytuł", "stage": "negotiation", "plan": {"expectedValue": {"amount": "300", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}
      """
    Then the response status is 200
    And the response field "title" is "null"
    And the response field "stage" is the text "negotiation"

  Scenario: The forecast of a period and how accurate the plans were
    Given the opportunity "0bb1e0a0-0000-4000-8000-000000000001" is opened with:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "proposal", "plan": {"expectedValue": {"amount": "1000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-10"}}
      """
    And the opportunity "0bb1e0a0-0000-4000-8000-000000000002" is opened with:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Ołówki", "stage": "negotiation", "plan": {"expectedValue": {"amount": "2000.50", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-20"}}
      """
    And the opportunity "0bb1e0a0-0000-4000-8000-000000000003" is opened with:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Zeszyty", "stage": "proposal", "plan": {"expectedValue": {"amount": "500", "currencyCode": "EUR"}, "expectedCloseOn": "2027-04-01"}}
      """
    When I send a "GET" request to "/crm/v1/forecast?from=2027-03-01&until=2027-03-31"
    Then the response body is:
      """
      {"from": "2027-03-01", "until": "2027-03-31", "lines": [{"currencyCode": "PLN", "opportunities": 2, "expected": "3000.5", "weighted": "2100.4"}]}
      """
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001/won" with body:
      """
      {"actualValue": {"amount": "900", "currencyCode": "PLN"}}
      """
    And I send a "GET" request to "/crm/v1/forecast-accuracy?from=2026-12-01&until=2026-12-01"
    Then the response field "opportunities" is:
      """
      [{"opportunityId": "0bb1e0a0-0000-4000-8000-000000000001", "currencyCode": "PLN", "firstPlan": {"amount": "1000", "closeOn": "2027-03-10"}, "lastPlan": {"amount": "1000", "closeOn": "2027-03-10"}, "revisions": 1, "status": "won", "actualAmount": "900", "closedAt": "2026-12-01T10:00:00.000000+00:00"}]
      """

  Scenario Outline: An opportunity breaking a rule of CRM is refused
    When I send a "PUT" request to "/crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001" with body:
      """
      <body>
      """
    Then the response is a 422 "<type>" problem saying "<detail>"

    Examples:
      | body                                                                                                                                                                         | type          | detail                                                         |
      | {"party": "0b5e4f7a-1c2d-4e3f-8a9b-0c1d2e3f4a5b", "title": "Długopisy", "stage": "proposal", "plan": {"expectedValue": {"amount": "1", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}} | refused       | Party 0b5e4f7a-1c2d-4e3f-8a9b-0c1d2e3f4a5b is not known to CRM |
      | {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "closing", "plan": {"expectedValue": {"amount": "1", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}  | refused       | Stage closing is not in the pipeline                           |
      | {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": " ", "stage": "proposal", "plan": {"expectedValue": {"amount": "1", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}         | invalid-value | An opportunity has a title                                     |
      | {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "Długopisy", "stage": "proposal", "plan": {"expectedValue": {"amount": "-1", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}} | invalid-value | An expected value is not negative                              |

  Scenario Outline: An opportunity whose values are not of their form cannot be read
    When I send a "<method>" request to "<path>" with body:
      """
      <body>
      """
    Then the response is a <status> "<type>" problem saying:
      """
      <detail>
      """

    Examples:
      | method | path                                                           | body                                                                                                                                                                       | status | type              | detail                                                                   |
      | PUT    | /crm/v1/opportunities/not-a-uuid                               | {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "D", "stage": "proposal", "plan": {"expectedValue": {"amount": "1", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}} | 400    | malformed-request | An opportunity id is a UUID, not not-a-uuid                              |
      | PUT    | /crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001     | {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "D", "stage": "Proposal", "plan": {"expectedValue": {"amount": "1", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}} | 400    | malformed-request | "Proposal" is not a stage: lowercase words joined by hyphens             |
      | PUT    | /crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001     | {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "D", "stage": "proposal", "plan": {"expectedValue": {"amount": "1,5", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}} | 400    | malformed-request | expectedValue.amount must be a decimal such as 1250.50, not "1,5"         |
      | PUT    | /crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001     | {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "D", "stage": "proposal", "plan": {"expectedValue": {"amount": "1", "currencyCode": "zł"}, "expectedCloseOn": "2027-03-31"}}  | 400    | malformed-request | expectedValue.currencyCode must be a code of ISO 4217 such as PLN, not "zł" |
      | PUT    | /crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000001     | {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "title": "D", "stage": "proposal", "plan": {"expectedValue": {"amount": "1", "currencyCode": "PLN"}, "expectedCloseOn": "31.03.2027"}} | 400    | malformed-request | expectedCloseOn must be a date such as 2027-03-31, not "31.03.2027"      |
      | PUT    | /crm/v1/opportunities/0bb1e0a0-0000-4000-8000-000000000009/won | {"actualValue": {"amount": "1", "currencyCode": "PLN"}}                                                                                                                    | 404    | not-found         | Opportunity 0bb1e0a0-0000-4000-8000-000000000009 does not exist          |

  Scenario Outline: A forecast asked for wrongly cannot be read
    When I send a "GET" request to "<path>"
    Then the response is a <status> "<type>" problem saying:
      """
      <detail>
      """

    Examples:
      | path                                                | status | type              | detail                                                     |
      | /crm/v1/forecast?from=2027-03-01                    | 400    | malformed-request | until is required                                          |
      | /crm/v1/forecast?from=2027-03-01&until=2027-02-30   | 400    | malformed-request | until must be a date such as 2027-03-31, not "2027-02-30" |
      | /crm/v1/forecast?from=2027-03-31&until=2027-03-01   | 422    | invalid-value     | A forecast ends no earlier than it starts                  |
      | /crm/v1/opportunities?party=ACME                    | 400    | malformed-request | party must be the UUID of a party, not "ACME"              |
