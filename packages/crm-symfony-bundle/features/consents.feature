Feature: Consents
  What a person allows: one consent per purpose and channel, given on terms, given again on other terms, withdrawn
  from now and given again, its whole history kept. Only persons CRM knows from Party give consents.

  Background:
    Given Party registered the person "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d"
    And Party registered the organisation "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" named "ACME"

  Scenario: A consent given is in force from when it is valid
    When I send a "PUT" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email" with body:
      """
      {"legalBasis": "consent", "validFrom": "2026-11-20T00:00:00+01:00", "source": {"kind": "web-form", "detail": "Formularz kontaktowy"}}
      """
    Then the response status is 204
    When I send a "GET" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email"
    Then the response body is:
      """
      {
        "person": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d",
        "purpose": "newsletter",
        "channel": "email",
        "validAt": "2026-12-01T10:00:00.000000+00:00",
        "inForce": true,
        "consent": {
          "purpose": "newsletter",
          "channel": "email",
          "legalBasis": "consent",
          "validFrom": "2026-11-19T23:00:00.000000+00:00",
          "validUntil": null,
          "endsAt": null,
          "endedBy": null,
          "source": {"kind": "web-form", "detail": "Formularz kontaktowy"},
          "givenAt": "2026-12-01T10:00:00.000000+00:00"
        }
      }
      """
    When I send a "GET" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email?validAt=2026-11-19T22:59:59%2B00:00"
    Then the response field "inForce" is "false"
    And the response field "consent" is "null"
    When I send a "GET" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/sms"
    Then the response field "inForce" is "false"

  Scenario: Given again on other terms, the new terms apply from their start, and the history is kept
    Given the consent of "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d" to "newsletter" through "email" is given with:
      """
      {"legalBasis": "consent", "validFrom": "2026-11-20T00:00:00+00:00", "source": {"kind": "web-form"}}
      """
    When I send a "PUT" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email" with body:
      """
      {"legalBasis": "consent", "validFrom": "2026-11-20T00:00:00+00:00", "source": {"kind": "web-form"}}
      """
    Then the response status is 204
    When I send a "PUT" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email" with body:
      """
      {"legalBasis": "consent", "validFrom": "2026-12-01T00:00:00+00:00", "validUntil": "2027-12-01T00:00:00+00:00", "source": {"kind": "phone-call", "detail": "Nagranie 42"}}
      """
    Then the response status is 204
    When I send a "GET" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d"
    Then the response field "consents" has 2 items
    And the response field "consents.0.endsAt" is the text "2026-12-01T00:00:00.000000+00:00"
    And the response field "consents.0.endedBy" is the text "replaced"
    And the response field "consents.1.validUntil" is the text "2027-12-01T00:00:00.000000+00:00"
    And the response field "consents.1.source" is:
      """
      {"kind": "phone-call", "detail": "Nagranie 42"}
      """

  Scenario: A consent withdrawn holds no more from now, again changes nothing, and it is given again
    Given the consent of "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d" to "newsletter" through "email" is given with:
      """
      {"legalBasis": "consent", "validFrom": "2026-11-20T00:00:00+00:00", "source": {"kind": "web-form"}}
      """
    When I send a "DELETE" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email"
    Then the response status is 204
    When I send a "DELETE" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email"
    Then the response status is 204
    When I send a "GET" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email"
    Then the response field "inForce" is "false"
    When I send a "GET" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d"
    Then the response field "consents.0.endedBy" is the text "withdrawn"
    And the response field "consents.0.endsAt" is the text "2026-12-01T10:00:00.000000+00:00"
    When I send a "PUT" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email" with body:
      """
      {"legalBasis": "consent", "source": {"kind": "web-form"}}
      """
    Then the response status is 204
    When I send a "GET" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email"
    Then the response field "inForce" is "true"
    And the response field "consent.validFrom" is the text "2026-12-01T10:00:00.000000+00:00"

  Scenario: The history of a consent is not rewritten
    Given the consent of "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d" to "newsletter" through "email" is given with:
      """
      {"legalBasis": "consent", "validFrom": "2026-11-20T00:00:00+00:00", "source": {"kind": "web-form"}}
      """
    When I send a "PUT" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email" with body:
      """
      {"legalBasis": "contract", "validFrom": "2026-11-01T00:00:00+00:00", "source": {"kind": "web-form"}}
      """
    Then the response is a 422 "refused" problem

  Scenario: Once Party erases a person, the detail of the source is gone, the consent stays provable
    Given the consent of "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d" to "newsletter" through "email" is given with:
      """
      {"legalBasis": "consent", "validFrom": "2026-11-20T00:00:00+00:00", "source": {"kind": "web-form", "detail": "Formularz kontaktowy"}}
      """
    And Party erased the personal data of "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d"
    When I send a "GET" request to "/crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email"
    Then the response field "inForce" is "true"
    And the response field "consent.source" is:
      """
      {"kind": "web-form", "detail": null}
      """

  Scenario Outline: A consent breaking a rule of CRM is refused
    When I send a "<method>" request to "<path>" with body:
      """
      <body>
      """
    Then the response is a 422 "<type>" problem saying "<detail>"

    Examples:
      | method | path                                                                       | body                                                                                                                             | type          | detail                                                                                     |
      | PUT    | /crm/v1/consents/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/newsletter/email     | {"legalBasis": "consent", "source": {"kind": "web-form"}}                                                                       | refused       | Party 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b is not a person known to CRM                    |
      | PUT    | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email     | {"legalBasis": "consent", "validFrom": "2026-12-01T00:00:00+00:00", "validUntil": "2026-12-01T00:00:00+00:00", "source": {"kind": "web-form"}} | invalid-value | A consent is valid until a moment after it is valid from                                   |
      | DELETE | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email     | {}                                                                                                                               | refused       | Consent of 7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d for newsletter through email was never given |

  Scenario Outline: A consent whose values are not of their form cannot be read
    When I send a "PUT" request to "<path>" with body:
      """
      <body>
      """
    Then the response is a <status> "<type>" problem saying:
      """
      <detail>
      """

    Examples:
      | path                                                                   | body                                                         | status | type              | detail                                                                                                        |
      | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/News%20Letter/email | {"legalBasis": "consent", "source": {"kind": "web-form"}}    | 400    | malformed-request | "News Letter" is not a purpose of consent: lowercase words joined by hyphens                                    |
      | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/E-mail   | {"legalBasis": "consent", "source": {"kind": "web-form"}}    | 400    | malformed-request | "E-mail" is not a channel of consent: lowercase words joined by hyphens                                         |
      | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email    | {"legalBasis": "gdpr", "source": {"kind": "web-form"}}       | 400    | malformed-request | "gdpr" is not a legal basis: consent, contract, legal_obligation, vital_interests, public_task, legitimate_interests |
      | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email    | {"legalBasis": "consent", "source": {"kind": "Web Form"}}    | 400    | malformed-request | "Web Form" is not a kind of source: lowercase words joined by hyphens                                           |
      | /crm/v1/consents/7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d/newsletter/email    | {"legalBasis": "consent"}                                    | 400    | malformed-request | source is required                                                                                            |
      | /crm/v1/consents/ACME/newsletter/email                                    | {"legalBasis": "consent", "source": {"kind": "web-form"}}    | 404    | not-found         | Party ACME is not known                                                                                       |
