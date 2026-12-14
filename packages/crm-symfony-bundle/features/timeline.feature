Feature: The timeline of a party
  What a party is about or took part in, latest first, retracted interactions left out; read further back with
  before. Once Party erases a person, the subjects and notes of the interactions about them are gone, the facts stay.

  Background:
    Given Party registered the organisation "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" named "ACME"
    And Party registered the person "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d"
    And the interaction "c0ffee00-0000-4000-8000-000000000001" is recorded with:
      """
      {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "call", "occurredAt": "2026-11-28T10:00:00+00:00", "participants": [{"party": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "role": "organizer"}], "subject": "Pierwszy kontakt"}
      """
    And the interaction "c0ffee00-0000-4000-8000-000000000002" is recorded with:
      """
      {"about": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "kind": "meeting", "occurredAt": "2026-11-30T14:05:00+00:00", "subject": "Spotkanie", "notes": "Ustalono warunki"}
      """
    And the interaction "c0ffee00-0000-4000-8000-000000000003" is recorded with:
      """
      {"about": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "kind": "note", "occurredAt": "2026-11-29T09:00:00+00:00", "subject": "Notatka o Janie", "notes": "Woli kontakt mailowy"}
      """

  Scenario: The timeline holds what the party is about or took part in, latest first
    When I send a "GET" request to "/crm/v1/parties/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/timeline"
    Then the response status is 200
    And the response field "party" is the text "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    And the response field "interactions.0.interactionId" is the text "c0ffee00-0000-4000-8000-000000000002"
    And the response field "interactions.1.interactionId" is the text "c0ffee00-0000-4000-8000-000000000001"
    And the response field "interactions" has 2 items
    When I send a "GET" request to "/crm/v1/parties/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/timeline"
    Then the response field "interactions.0.interactionId" is the text "c0ffee00-0000-4000-8000-000000000003"
    And the response field "interactions.1.interactionId" is the text "c0ffee00-0000-4000-8000-000000000001"

  Scenario: A timeline is read a page at a time, further back with before
    When I send a "GET" request to "/crm/v1/parties/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/timeline?limit=1"
    Then the response field "interactions" has 1 items
    And the response field "interactions.0.subject" is the text "Spotkanie"
    When I send a "GET" request to "/crm/v1/parties/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/timeline?limit=1&before=2026-11-30T15:05:00%2B01:00"
    Then the response field "interactions.0.subject" is the text "Pierwszy kontakt"

  Scenario: Once Party erases a person, the subjects and notes about them are gone, the interactions stay
    Given Party erased the personal data of "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d"
    When I send a "GET" request to "/crm/v1/parties/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/timeline"
    Then the response field "interactions.0" is:
      """
      {
        "interactionId": "c0ffee00-0000-4000-8000-000000000003",
        "about": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d",
        "kind": "note",
        "occurredAt": "2026-11-29T09:00:00.000000+00:00",
        "participants": [],
        "subject": null,
        "notes": null
      }
      """
    And the response field "interactions.1.subject" is the text "Pierwszy kontakt"

  Scenario Outline: A timeline asked for wrongly cannot be read
    When I send a "GET" request to "<path>"
    Then the response is a <status> "<type>" problem saying "<detail>"

    Examples:
      | path                                                                  | status | type              | detail                                     |
      | /crm/v1/parties/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/timeline?limit=0   | 400    | malformed-request | limit must be a whole number from 1 to 500 |
      | /crm/v1/parties/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/timeline?limit=501 | 400    | malformed-request | limit must be a whole number from 1 to 500 |
      | /crm/v1/parties/ACME/timeline                                           | 404    | not-found         | Party ACME is not known                    |
