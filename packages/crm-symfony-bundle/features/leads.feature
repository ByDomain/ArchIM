Feature: Leads
  A prospect not yet a party, under an id the client chooses: captured with its prospect, which never changes,
  qualified or disqualified, and converted once into a party with the opportunity it opens: a party Party registers
  for it, answering later, or one CRM knows already. Its prospect's personal data is erased in CRM until it converts.

  Background:
    Given Party registered the organisation "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" named "ACME"

  Scenario: A lead is captured under the id the client chose, and the same prospect again captures nothing
    When I send a "PUT" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001" with body:
      """
      {"prospect": {"kind": "person", "firstName": "Anna", "lastName": "Nowak"}}
      """
    Then the response status is 201
    And the response header "Location" is "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001"
    And the response body is:
      """
      {
        "leadId": "1ead0000-0000-4000-8000-000000000001",
        "prospect": {"kind": "person", "firstName": "Anna", "lastName": "Nowak"},
        "status": "captured",
        "disqualificationReason": null,
        "conversionRefusal": null,
        "party": null,
        "opportunity": null,
        "capturedAt": "2026-12-01T10:00:00.000000+00:00",
        "convertedAt": null
      }
      """
    When I send a "PUT" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001" with body:
      """
      {"prospect": {"kind": "person", "firstName": "Anna", "lastName": "Nowak"}}
      """
    Then the response status is 200
    When I send a "PUT" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001" with body:
      """
      {"prospect": {"kind": "person", "firstName": "Anna", "lastName": "Kowalska"}}
      """
    Then the response is a 409 "conflict" problem saying "Lead 1ead0000-0000-4000-8000-000000000001 was captured with another prospect; the prospect of a lead never changes"

  Scenario: Leads are read by status
    Given the lead "1ead0000-0000-4000-8000-000000000001" is captured with:
      """
      {"prospect": {"kind": "person", "firstName": "Anna", "lastName": "Nowak"}}
      """
    And the lead "1ead0000-0000-4000-8000-000000000002" is captured with:
      """
      {"prospect": {"kind": "organization", "name": "Biuro Plus"}}
      """
    And the lead "1ead0000-0000-4000-8000-000000000002" is qualified
    When I send a "GET" request to "/crm/v1/leads?status=qualified"
    Then the response field "leads" has 1 items
    And the response field "leads.0.prospect" is:
      """
      {"kind": "organization", "name": "Biuro Plus"}
      """
    When I send a "GET" request to "/crm/v1/leads"
    Then the response field "leads" has 2 items

  Scenario: A lead disqualified for a reason, and then neither qualified nor disqualified for another
    Given the lead "1ead0000-0000-4000-8000-000000000001" is captured with:
      """
      {"prospect": {"kind": "person", "firstName": "Anna", "lastName": "Nowak"}}
      """
    When I send a "PUT" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/disqualification" with body:
      """
      {"reason": "no-budget"}
      """
    Then the response status is 204
    When I send a "PUT" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/disqualification" with body:
      """
      {"reason": "no-budget"}
      """
    Then the response status is 204
    When I send a "GET" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001"
    Then the response field "status" is the text "disqualified"
    And the response field "disqualificationReason" is the text "no-budget"
    When I send a "PUT" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/qualification"
    Then the response is a 422 "refused" problem saying "Lead 1ead0000-0000-4000-8000-000000000001 is disqualified: it is not qualified"

  Scenario: A lead converted into a party Party registers for it: converting until Party answers
    Given the lead "1ead0000-0000-4000-8000-000000000001" is captured with:
      """
      {"prospect": {"kind": "person", "firstName": "Anna", "lastName": "Nowak"}}
      """
    And the lead "1ead0000-0000-4000-8000-000000000001" is qualified
    When I send a "POST" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/conversion" with body:
      """
      {"opportunity": {"title": "Pióra dla Anny", "stage": "qualification", "plan": {"expectedValue": {"amount": "800", "currencyCode": "PLN"}, "expectedCloseOn": "2027-02-28"}}}
      """
    Then the response status is 202
    And the response field "status" is the text "converting"
    And CRM sent Party 1 commands
    When I send a "POST" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/conversion" with body:
      """
      {"opportunity": {"title": "Pióra dla Anny", "stage": "qualification", "plan": {"expectedValue": {"amount": "800", "currencyCode": "PLN"}, "expectedCloseOn": "2027-02-28"}}}
      """
    Then the response is a 422 "refused" problem saying "Lead 1ead0000-0000-4000-8000-000000000001 is converting: only a qualified lead is converted"
    Given Party answers the registration of the party of the lead "1ead0000-0000-4000-8000-000000000001": "registered"
    When I send a "GET" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001"
    Then the response field "status" is the text "converted"
    And the response field "party" is the text "1c3e32f7-74ac-5760-bb6b-a2798fee0077"
    And the response field "opportunity" is the text "8e5a56c5-3550-5d04-8eef-731f593bc740"
    When I send a "GET" request to "/crm/v1/opportunities/8e5a56c5-3550-5d04-8eef-731f593bc740"
    Then the response field "party" is the text "1c3e32f7-74ac-5760-bb6b-a2798fee0077"
    And the response field "title" is the text "Pióra dla Anny"
    And the response field "probability" is "10"

  Scenario: Party refusing the registration leaves the lead qualified, with the reason
    Given the lead "1ead0000-0000-4000-8000-000000000001" is captured with:
      """
      {"prospect": {"kind": "person", "firstName": "Anna", "lastName": "Nowak"}}
      """
    And the lead "1ead0000-0000-4000-8000-000000000001" is qualified
    When I send a "POST" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/conversion" with body:
      """
      {"opportunity": {"title": "Pióra dla Anny", "stage": "qualification", "plan": {"expectedValue": {"amount": "800", "currencyCode": "PLN"}, "expectedCloseOn": "2027-02-28"}}}
      """
    And Party answers the registration of the party of the lead "1ead0000-0000-4000-8000-000000000001": "refused: already registered with other data"
    And I send a "GET" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001"
    Then the response field "status" is the text "qualified"
    And the response field "conversionRefusal" is the text "already registered with other data"

  Scenario: A lead converted into a party CRM knows, at once, its own data erased as the party's is Party's
    Given the lead "1ead0000-0000-4000-8000-000000000001" is captured with:
      """
      {"prospect": {"kind": "organization", "name": "ACME"}}
      """
    And the lead "1ead0000-0000-4000-8000-000000000001" is qualified
    When I send a "POST" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/conversion" with body:
      """
      {"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "opportunity": {"title": "Długopisy", "stage": "proposal", "plan": {"expectedValue": {"amount": "12000", "currencyCode": "PLN"}, "expectedCloseOn": "2027-03-31"}}}
      """
    Then the response status is 200
    And the response field "status" is the text "converted"
    And the response field "party" is the text "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    And the response field "prospect" is:
      """
      {"kind": "organization", "name": null}
      """
    And CRM sent Party 0 commands
    When I send a "GET" request to "/crm/v1/opportunities?party=3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response field "opportunities.0.opportunityId" is the text "8e5a56c5-3550-5d04-8eef-731f593bc740"

  Scenario: A lead's personal data erased: its names are gone, and it has no data left to register
    Given the lead "1ead0000-0000-4000-8000-000000000001" is captured with:
      """
      {"prospect": {"kind": "person", "firstName": "Anna", "lastName": "Nowak"}}
      """
    And the lead "1ead0000-0000-4000-8000-000000000001" is qualified
    When I send a "DELETE" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/personal-data"
    Then the response status is 204
    When I send a "DELETE" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/personal-data"
    Then the response status is 204
    When I send a "GET" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001"
    Then the response field "prospect" is:
      """
      {"kind": "person", "firstName": null, "lastName": null}
      """
    When I send a "PUT" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001" with body:
      """
      {"prospect": {"kind": "person", "firstName": "Anna", "lastName": "Nowak"}}
      """
    Then the response is a 409 "conflict" problem saying "Lead 1ead0000-0000-4000-8000-000000000001: the personal data of its prospect was erased, and is not given again"
    When I send a "POST" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/conversion" with body:
      """
      {"opportunity": {"title": "Pióra", "stage": "qualification", "plan": {"expectedValue": {"amount": "800", "currencyCode": "PLN"}, "expectedCloseOn": "2027-02-28"}}}
      """
    Then the response is a 422 "refused" problem saying "Lead 1ead0000-0000-4000-8000-000000000001 has no data left to register: its personal data was erased"

  Scenario: The personal data of a lead converting into a party Party registers is erased in Party, not here
    Given the lead "1ead0000-0000-4000-8000-000000000001" is captured with:
      """
      {"prospect": {"kind": "person", "firstName": "Anna", "lastName": "Nowak"}}
      """
    And the lead "1ead0000-0000-4000-8000-000000000001" is qualified
    When I send a "POST" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/conversion" with body:
      """
      {"opportunity": {"title": "Pióra", "stage": "qualification", "plan": {"expectedValue": {"amount": "800", "currencyCode": "PLN"}, "expectedCloseOn": "2027-02-28"}}}
      """
    And I send a "DELETE" request to "/crm/v1/leads/1ead0000-0000-4000-8000-000000000001/personal-data"
    Then the response is a 422 "refused" problem saying "Lead 1ead0000-0000-4000-8000-000000000001 is converting: the personal data of the party it becomes is erased in Party"

  Scenario Outline: A lead whose values are not of their form, or break a rule, cannot be captured
    When I send a "<method>" request to "<path>" with body:
      """
      <body>
      """
    Then the response is a <status> "<type>" problem saying:
      """
      <detail>
      """

    Examples:
      | method | path                                                             | body                                                                   | status | type              | detail                                                                      |
      | PUT    | /crm/v1/leads/not-a-uuid                                         | {"prospect": {"kind": "organization", "name": "Biuro Plus"}}           | 400    | malformed-request | A lead id is a UUID, not not-a-uuid                                         |
      | PUT    | /crm/v1/leads/1ead0000-0000-4000-8000-000000000001               | {"prospect": {"kind": "company", "name": "Biuro Plus"}}                | 400    | malformed-request | "company" is not a kind of prospect: person or organization                 |
      | PUT    | /crm/v1/leads/1ead0000-0000-4000-8000-000000000001               | {"prospect": {"kind": "person", "firstName": "Anna"}}                  | 400    | malformed-request | prospect.lastName is required                                               |
      | PUT    | /crm/v1/leads/1ead0000-0000-4000-8000-000000000001               | {"prospect": {"kind": "person", "firstName": " ", "lastName": "Nowak"}} | 422    | invalid-value     | A prospect has a first name                                                 |
      | PUT    | /crm/v1/leads/1ead0000-0000-4000-8000-000000000009/qualification | {}                                                                     | 404    | not-found         | Lead 1ead0000-0000-4000-8000-000000000009 does not exist                     |
      | PUT    | /crm/v1/leads/not-a-uuid/disqualification                        | {"reason": "no-budget"}                                                | 404    | not-found         | Lead not-a-uuid does not exist                                              |

  Scenario: Leads asked for by a status that is not one cannot be read
    When I send a "GET" request to "/crm/v1/leads?status=won"
    Then the response is a 400 "malformed-request" problem saying:
      """
      "won" is not a status of a lead: captured, qualified, disqualified, converting, converted
      """
