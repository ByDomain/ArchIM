Feature: Catalog entries
  An entry offers one product definition, named by the id of Product's public events, with a name and a description
  per locale, in channels, from validFrom to validTo (both inclusive), with open metadata. It is drafted under a UUID
  the client chooses by the first PUT, and its whole content replaced by every later one; the same content again
  changes nothing. It is drafted only for a definition Catalog knows as published during its validity, as Catalog
  knows it from Product's public events.

  Background:
    Given Product published the product type "pen-p100" from "2026-11-01T00:00:00+00:00"

  Scenario: An entry is drafted under the client's id, with its content as Catalog publishes it
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {
        "product": "pen-p100",
        "texts": [
          {"locale": "pl-PL", "name": "Długopis P-100", "description": "Długopis kulkowy"},
          {"locale": "de-DE", "name": "Kugelschreiber P-100"}
        ],
        "channels": ["web", "shop"],
        "validFrom": "2026-12-01T00:00:00+00:00",
        "metadata": [{"key": "campaign", "value": "winter-2026"}, {"key": "badge", "value": "new"}]
      }
      """
    Then the response status is 201
    And the response header "Location" is "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001"
    And the response body is:
      """
      {
        "entryId": "c0ffee00-0000-4000-8000-000000000001",
        "product": "pen-p100",
        "status": "draft",
        "texts": [
          {"locale": "de-DE", "name": "Kugelschreiber P-100", "description": ""},
          {"locale": "pl-PL", "name": "Długopis P-100", "description": "Długopis kulkowy"}
        ],
        "channels": ["shop", "web"],
        "validFrom": "2026-12-01T00:00:00.000000+00:00",
        "validTo": null,
        "metadata": [{"key": "badge", "value": "new"}, {"key": "campaign", "value": "winter-2026"}],
        "categories": [],
        "withdrawnFrom": null,
        "withdrawalReason": null
      }
      """
    And Catalog recorded 1 events for the entry "c0ffee00-0000-4000-8000-000000000001"
    When I send a "GET" request to "/catalog/v1/entries/C0FFEE00-0000-4000-8000-000000000001"
    Then the response status is 200
    And the response field "entryId" is the text "c0ffee00-0000-4000-8000-000000000001"
    And the response field "status" is the text "draft"

  Scenario: A draft may lack texts and channels, and moments with another offset are read in UTC
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"product": "pen-p100", "validFrom": "2026-12-01T01:00:00+01:00", "validTo": "2027-12-31T23:59:59.999999+01:00"}
      """
    Then the response status is 201
    And the response field "texts" is "[]"
    And the response field "channels" is "[]"
    And the response field "validFrom" is the text "2026-12-01T00:00:00.000000+00:00"
    And the response field "validTo" is the text "2027-12-31T22:59:59.999999+00:00"

  Scenario: Every later PUT replaces the whole content; the same content again changes nothing
    Given the entry "c0ffee00-0000-4000-8000-000000000001" is drafted with:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100"}], "channels": ["web"], "metadata": [{"key": "badge", "value": "new"}]}
      """
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100 Pro"}], "channels": ["web", "shop"]}
      """
    Then the response status is 200
    And the response field "texts" is:
      """
      [{"locale": "pl-PL", "name": "Długopis P-100 Pro", "description": ""}]
      """
    And the response field "channels" is:
      """
      ["shop", "web"]
      """
    And the response field "metadata" is "[]"
    And Catalog recorded 2 events for the entry "c0ffee00-0000-4000-8000-000000000001"
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"product": "pen-p100", "channels": ["shop", "web"], "texts": [{"locale": "pl-PL", "name": "Długopis P-100 Pro", "description": ""}]}
      """
    Then the response status is 200
    And Catalog recorded 2 events for the entry "c0ffee00-0000-4000-8000-000000000001"

  Scenario: An entry offers one product for good
    Given Product published the product type "pen-p200" from "2026-11-01T00:00:00+00:00"
    And the entry "c0ffee00-0000-4000-8000-000000000001" is drafted with:
      """
      {"product": "pen-p100"}
      """
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"product": "pen-p200"}
      """
    Then the response is a 409 "conflict" problem saying "Entry c0ffee00-0000-4000-8000-000000000001 offers product pen-p100; another product is another entry"
    And Catalog recorded 1 events for the entry "c0ffee00-0000-4000-8000-000000000001"

  Scenario: An entry of a definition Catalog does not know as published is refused
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"product": "pen-p999"}
      """
    Then the response is a 422 "refused" problem saying "Product pen-p999 is not published during the entry's validity"
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"product": "pen-p100", "validFrom": "2026-10-01T00:00:00+00:00", "validTo": "2026-10-31T23:59:59+00:00"}
      """
    Then the response is a 422 "refused" problem saying "Product pen-p100 is not published during the entry's validity"
    And Catalog recorded 0 events for the entry "c0ffee00-0000-4000-8000-000000000001"

  Scenario: An entry is placed only in categories of its channels' trees
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"product": "pen-p100", "channels": ["web"], "categories": [{"channel": "web", "category": "pens"}]}
      """
    Then the response is a 422 "refused" problem saying "Category web/pens is not in the category tree of its channel"
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"product": "pen-p100", "channels": ["web"], "categories": [{"channel": "shop", "category": "pens"}]}
      """
    Then the response is a 422 "invalid-value" problem saying "Category shop/pens is in a channel the entry is not offered in"

  Scenario Outline: Content Catalog does not accept: <case>
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      <body>
      """
    Then the response is a 422 "invalid-value" problem saying "<detail>"
    And Catalog recorded 0 events for the entry "c0ffee00-0000-4000-8000-000000000001"

    Examples:
      | case                     | body                                                                                                               | detail                                                   |
      | two texts in one locale  | {"product": "pen-p100", "texts": [{"locale": "pl", "name": "A"}, {"locale": "pl", "name": "B"}]}                     | An entry has one text per locale                         |
      | an empty name            | {"product": "pen-p100", "texts": [{"locale": "pl", "name": ""}]}                                                    | An entry has a name in every locale it has a text in     |
      | a channel twice          | {"product": "pen-p100", "channels": ["web", "web"]}                                                                 | A channel is named once                                  |
      | a metadata key twice     | {"product": "pen-p100", "metadata": [{"key": "badge", "value": "new"}, {"key": "badge", "value": "hot"}]}             | Metadata key badge is given twice; an entry has one value per key |
      | a validity ending early  | {"product": "pen-p100", "validFrom": "2027-01-01T00:00:00+00:00", "validTo": "2026-12-01T00:00:00+00:00"}            | Validity.validTo must be greater than or equal to validFrom |

  Scenario Outline: A request that cannot be read: <case>
    When I send a "PUT" request to "<path>" with body:
      """
      <body>
      """
    Then the response is a 400 "malformed-request" problem saying:
      """
      <detail>
      """

    Examples:
      | case                   | path                                                       | body                                                                   | detail                                                                    |
      | no product             | /catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001   | {"channels": ["web"]}                                                  | product is required                                                       |
      | an id that is no UUID  | /catalog/v1/entries/pen                                    | {"product": "pen-p100"}                                                | An entry id is a UUID, not pen                                            |
      | a channel out of form  | /catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001   | {"product": "pen-p100", "channels": ["Web Shop"]}                      | "Web Shop" is not a channel: lowercase words joined by hyphens            |
      | a locale out of form   | /catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001   | {"product": "pen-p100", "texts": [{"locale": "polish", "name": "A"}]}  | "polish" is not a locale such as pl or pl-PL                              |
      | a metadata key         | /catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001   | {"product": "pen-p100", "metadata": [{"key": "Badge", "value": "new"}]} | metadata[0].key is a lower-case letter, then at most 63 lower-case letters, digits, _, . and -, not Badge |

  Scenario: An entry that does not exist is not found
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000009"
    Then the response is a 404 "not-found" problem saying "Entry c0ffee00-0000-4000-8000-000000000009 does not exist"
    When I send a "GET" request to "/catalog/v1/entries/pen"
    Then the response is a 404 "not-found" problem saying "Entry pen does not exist"

  Scenario: Every entry of a product, whatever its state
    Given the entry "c0ffee00-0000-4000-8000-000000000002" is drafted with:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100"}], "channels": ["web"]}
      """
    And the entry "c0ffee00-0000-4000-8000-000000000001" is drafted with:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100"}], "channels": ["shop"]}
      """
    And the entry "c0ffee00-0000-4000-8000-000000000001" is published
    When I send a "GET" request to "/catalog/v1/products/pen-p100/entries"
    Then the response status is 200
    And the response field "entries" has 2 items
    And the response field "entries.0.entryId" is the text "c0ffee00-0000-4000-8000-000000000001"
    And the response field "entries.0.status" is the text "published"
    And the response field "entries.1.status" is the text "draft"
    When I send a "GET" request to "/catalog/v1/products/pen-p999/entries"
    Then the response body is:
      """
      {"entries": []}
      """
