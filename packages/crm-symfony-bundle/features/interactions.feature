Feature: Interactions
  What happened in the relationship with a party, under ids clients choose: about one party CRM knows from Party, with
  other parties as organizer or participant. The first PUT records it, every later one amends its whole content, and
  whom it is about never changes. One recorded by mistake is retracted.

  Background:
    Given Party registered the organisation "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" named "ACME"
    And Party registered the person "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d"

  Scenario: An interaction is recorded under the id the client chose, and read
    When I send a "PUT" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {
        "about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b",
        "kind": "call",
        "occurredAt": "2026-11-30T15:05:00+01:00",
        "participants": [{"party": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "role": "organizer"}],
        "subject": "Oferta na długopisy",
        "notes": "Klient prosi o wycenę 500 sztuk"
      }
      """
    Then the response status is 201
    And the response header "Location" is "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001"
    And the response body is:
      """
      {
        "interactionId": "c0ffee00-0000-4000-8000-000000000001",
        "about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b",
        "kind": "call",
        "occurredAt": "2026-11-30T14:05:00.000000+00:00",
        "participants": [{"party": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "role": "organizer"}],
        "subject": "Oferta na długopisy",
        "notes": "Klient prosi o wycenę 500 sztuk",
        "retracted": false
      }
      """
    When I send a "GET" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the response status is 200
    And the response field "subject" is the text "Oferta na długopisy"

  Scenario: A later PUT amends the whole content, and the same content again records nothing
    Given the interaction "c0ffee00-0000-4000-8000-000000000001" is recorded with:
      """
      {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Oferta"}
      """
    When I send a "PUT" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "email", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Wycena wysłana"}
      """
    Then the response status is 200
    And the response field "kind" is the text "email"
    And the response field "notes" is the text ""
    When I send a "PUT" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "email", "occurredAt": "2026-11-30T15:05:00+01:00", "participants": [], "subject": "Wycena wysłana", "notes": ""}
      """
    Then the response status is 200
    And CRM recorded 2 events for the interaction "c0ffee00-0000-4000-8000-000000000001"

  Scenario: Whom an interaction is about never changes
    Given the interaction "c0ffee00-0000-4000-8000-000000000001" is recorded with:
      """
      {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Oferta"}
      """
    When I send a "PUT" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"about": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Oferta"}
      """
    Then the response is a 409 "conflict" problem saying "Interaction c0ffee00-0000-4000-8000-000000000001 is about 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b; whom an interaction is about never changes"
    And CRM recorded 1 events for the interaction "c0ffee00-0000-4000-8000-000000000001"

  Scenario: An interaction retracted leaves the timelines, stays readable, and is amended no more
    Given the interaction "c0ffee00-0000-4000-8000-000000000001" is recorded with:
      """
      {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Pomyłka"}
      """
    When I send a "DELETE" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the response status is 204
    When I send a "DELETE" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the response status is 204
    And CRM recorded 2 events for the interaction "c0ffee00-0000-4000-8000-000000000001"
    When I send a "GET" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001"
    Then the response field "retracted" is "true"
    When I send a "GET" request to "/crm/v1/parties/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/timeline"
    Then the response field "interactions" has 0 items
    When I send a "PUT" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Pomyłka"}
      """
    Then the response is a 422 "refused" problem saying "Interaction c0ffee00-0000-4000-8000-000000000001 is retracted"

  Scenario: An interaction that does not exist is not found
    When I send a "GET" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000009"
    Then the response is a 404 "not-found" problem saying "Interaction c0ffee00-0000-4000-8000-000000000009 does not exist"
    When I send a "DELETE" request to "/crm/v1/interactions/not-a-uuid"
    Then the response is a 404 "not-found" problem saying "Interaction not-a-uuid does not exist"

  Scenario Outline: An interaction breaking a rule of CRM is refused
    When I send a "PUT" request to "/crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      <body>
      """
    Then the response is a 422 "<type>" problem saying "<detail>"

    Examples:
      | body                                                                                                                                                                                                                                                                       | type          | detail                                                                                      |
      | {"about": "0b5e4f7a-1c2d-4e3f-8a9b-0c1d2e3f4a5b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Oferta"}                                                                                                                                          | refused       | Party 0b5e4f7a-1c2d-4e3f-8a9b-0c1d2e3f4a5b is not known to CRM                              |
      | {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "participants": [{"party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "role": "participant"}], "subject": "Oferta"}                                               | refused       | Party 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b is what the interaction is about, not a participant |
      | {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "participants": [{"party": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "role": "organizer"}, {"party": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "role": "participant"}], "subject": "Oferta"} | invalid-value | A party takes part in an interaction once                                                    |
      | {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": " "}                                                                                                                                               | invalid-value | An interaction has a subject                                                                 |

  Scenario Outline: An interaction whose values are not of their form cannot be read
    When I send a "PUT" request to "<path>" with body:
      """
      <body>
      """
    Then the response is a 400 "malformed-request" problem saying:
      """
      <detail>
      """

    Examples:
      | path                                                      | body                                                                                                                                                                  | detail                                                        |
      | /crm/v1/interactions/not-a-uuid                           | {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Oferta"}                                     | An interaction id is a UUID, not not-a-uuid                   |
      | /crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001 | {"about": "ACME", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Oferta"}                                                                     | about must be the UUID of a party, not "ACME"                 |
      | /crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001 | {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "Phone Call", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Oferta"}                               | "Phone Call" is not a kind of interaction: lowercase words joined by hyphens |
      | /crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001 | {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-30T14:05:00+00:00", "participants": [{"party": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "role": "host"}], "subject": "Oferta"} | "host" is not a role of a participant: organizer or participant |
      | /crm/v1/interactions/c0ffee00-0000-4000-8000-000000000001 | {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "subject": "Oferta"}                                                                                | occurredAt is required                                        |
