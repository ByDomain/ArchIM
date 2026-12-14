Feature: Searching what a channel offers
  The offer of a channel in a locale at a moment, narrowed by every criterion given: words of the text or of the
  product's name, a category with the categories below it, features of the product's version valid then and metadata
  of the entry.

  Background:
    Given Product published the product type "pen-p100" in the colours "blue, black" from "2026-11-01T00:00:00+00:00"
    And Product published the product type "pen-r200" in the colours "red" from "2026-11-01T00:00:00+00:00"
    And the category tree of "web" is:
      """
      [
        {"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra"}]},
        {"id": "ballpoint-pens", "parent": "pens", "names": [{"locale": "pl-PL", "name": "Długopisy"}]}
      ]
      """
    And the entry "c0ffee00-0000-4000-8000-000000000001" is drafted with:
      """
      {
        "product": "pen-p100",
        "texts": [{"locale": "pl-PL", "name": "Długopis P-100", "description": "Długopis kulkowy"}],
        "channels": ["web"],
        "metadata": [{"key": "badge", "value": "new"}],
        "categories": [{"channel": "web", "category": "ballpoint-pens"}]
      }
      """
    And the entry "c0ffee00-0000-4000-8000-000000000001" is published
    And the entry "c0ffee00-0000-4000-8000-000000000002" is drafted with:
      """
      {
        "product": "pen-r200",
        "texts": [{"locale": "pl-PL", "name": "Czerwony długopis R-200", "description": "Atrament żelowy"}],
        "channels": ["web"],
        "metadata": [{"key": "badge", "value": "sale"}, {"key": "priority", "value": "1"}],
        "categories": [{"channel": "web", "category": "pens"}]
      }
      """
    And the entry "c0ffee00-0000-4000-8000-000000000002" is published
    And "jan" is an active account
    And "jan" holds "catalog.view"
    And I am "jan"

  Scenario: A search without criteria is the offer
    When I send a "POST" request to "/catalog/v1/offer/search" with body:
      """
      {"channel": "web", "locale": "pl-PL", "validAt": "2027-01-15T00:00:00+00:00"}
      """
    Then the response status is 200
    And the response field "offer" has 2 items
    And the response field "offer.0.entryId" is the text "c0ffee00-0000-4000-8000-000000000002"
    And the response field "offer.1.entryId" is the text "c0ffee00-0000-4000-8000-000000000001"

  Scenario: A search looks at the moment asked about, now unless given
    When I send a "POST" request to "/catalog/v1/offer/search" with body:
      """
      {"channel": "web", "locale": "pl-PL", "validAt": "2026-10-15T00:00:00+00:00"}
      """
    Then the response body is:
      """
      {"offer": []}
      """
    When I send a "POST" request to "/catalog/v1/offer/search" with body:
      """
      {"channel": "web", "locale": "pl-PL"}
      """
    Then the response field "offer" has 2 items

  Scenario Outline: Each criterion narrows the offer
    When I send a "POST" request to "/catalog/v1/offer/search" with body:
      """
      {"channel": "web", "locale": "pl-PL", <criteria>}
      """
    Then the response status is 200
    And the response field "offer" is:
      """
      <offer>
      """

    Examples:
      | criteria                                                         | offer                                                                                     |
      | "text": "kulkowy"                                                | [{"entryId": "c0ffee00-0000-4000-8000-000000000001", "product": "pen-p100", "name": "Długopis P-100", "description": "Długopis kulkowy", "metadata": [{"key": "badge", "value": "new"}], "productVersion": 1, "productName": "pen-p100"}] |
      | "text": "pen-r200"                                               | [{"entryId": "c0ffee00-0000-4000-8000-000000000002", "product": "pen-r200", "name": "Czerwony długopis R-200", "description": "Atrament żelowy", "metadata": [{"key": "badge", "value": "sale"}, {"key": "priority", "value": "1"}], "productVersion": 1, "productName": "pen-r200"}] |
      | "category": "ballpoint-pens"                                     | [{"entryId": "c0ffee00-0000-4000-8000-000000000001", "product": "pen-p100", "name": "Długopis P-100", "description": "Długopis kulkowy", "metadata": [{"key": "badge", "value": "new"}], "productVersion": 1, "productName": "pen-p100"}] |
      | "features": [{"name": "colour", "value": "red"}]                 | [{"entryId": "c0ffee00-0000-4000-8000-000000000002", "product": "pen-r200", "name": "Czerwony długopis R-200", "description": "Atrament żelowy", "metadata": [{"key": "badge", "value": "sale"}, {"key": "priority", "value": "1"}], "productVersion": 1, "productName": "pen-r200"}] |
      | "metadata": [{"key": "badge", "value": "new"}]                   | [{"entryId": "c0ffee00-0000-4000-8000-000000000001", "product": "pen-p100", "name": "Długopis P-100", "description": "Długopis kulkowy", "metadata": [{"key": "badge", "value": "new"}], "productVersion": 1, "productName": "pen-p100"}] |
      | "features": [{"name": "length", "value": "200"}]                 | []                                                                                        |
      | "text": "ołówek"                                                 | []                                                                                        |

  Scenario Outline: A category takes in the categories below it, and a feature may be asked about without a value
    When I send a "POST" request to "/catalog/v1/offer/search" with body:
      """
      {"channel": "web", "locale": "pl-PL", <criteria>}
      """
    Then the response status is 200
    And the response field "offer" has <count> items

    Examples:
      | criteria                                                                     | count |
      | "category": "pens"                                                           | 2     |
      | "features": [{"name": "colour"}]                                             | 2     |
      | "features": [{"name": "length", "value": "120"}, {"name": "tip", "value": "0.7"}] | 2     |
      | "category": "pens", "features": [{"name": "colour", "value": "blue"}]         | 1     |
      | "metadata": [{"key": "badge", "value": "sale"}, {"key": "priority", "value": "2"}] | 0  |

  Scenario Outline: A search whose values are not of their form cannot be read
    When I send a "POST" request to "/catalog/v1/offer/search" with body:
      """
      {"channel": "web", "locale": "pl-PL", <criteria>}
      """
    Then the response is a 400 "malformed-request" problem saying:
      """
      <detail>
      """

    Examples:
      | criteria                                                                         | detail                                                            |
      | "category": "Pens"                                                               | "Pens" is not a category id: lowercase words joined by hyphens    |
      | "features": [{"name": ""}]                                                       | A feature is named                                                |
      | "metadata": [{"key": "badge", "value": "new"}, {"key": "badge", "value": "sale"}] | Metadata key badge is given twice; a search filters by one value per key |
