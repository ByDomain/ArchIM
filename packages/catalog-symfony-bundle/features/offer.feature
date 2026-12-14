Feature: What a channel offers
  The offer of a channel in a locale at a moment: published entries offered in the channel, with a text in the locale,
  valid then and not withdrawn from then, whose definition has a version valid then, with that version's number and
  name. A new version of a definition reaches the offer without touching the entry.

  Background:
    Given Product published the version 1 of the product type "pen-p100" named "Pen P-100" from "2026-11-01T00:00:00+00:00"
    And Product published the version 2 of the product type "pen-p100" named "Pen P-100 Pro" from "2027-03-01T00:00:00+00:00"
    And the entry "c0ffee00-0000-4000-8000-000000000001" is drafted with:
      """
      {
        "product": "pen-p100",
        "texts": [{"locale": "pl-PL", "name": "Długopis P-100", "description": "Długopis kulkowy"}],
        "channels": ["web"],
        "validFrom": "2026-12-01T00:00:00+00:00",
        "metadata": [{"key": "badge", "value": "new"}]
      }
      """
    And the entry "c0ffee00-0000-4000-8000-000000000001" is published

  Scenario: The offer shows the version of the definition valid at the moment asked about
    When I send a "GET" request to "/catalog/v1/offer?channel=web&locale=pl-PL&validAt=2027-01-15T00:00:00%2B00:00"
    Then the response status is 200
    And the response body is:
      """
      {
        "offer": [
          {
            "entryId": "c0ffee00-0000-4000-8000-000000000001",
            "product": "pen-p100",
            "name": "Długopis P-100",
            "description": "Długopis kulkowy",
            "metadata": [{"key": "badge", "value": "new"}],
            "productVersion": 1,
            "productName": "Pen P-100"
          }
        ]
      }
      """
    When I send a "GET" request to "/catalog/v1/offer?channel=web&locale=pl-PL&validAt=2027-03-01T00:00:00%2B00:00"
    Then the response field "offer.0.productVersion" is "2"
    And the response field "offer.0.productName" is the text "Pen P-100 Pro"

  Scenario: Only what is offered in the channel, in the locale, valid and published then
    Given the entry "c0ffee00-0000-4000-8000-000000000002" is drafted with:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100 szkic"}], "channels": ["web"]}
      """
    When I send a "GET" request to "/catalog/v1/offer?channel=web&locale=pl-PL"
    Then the response field "offer" has 1 items
    When I send a "GET" request to "/catalog/v1/offer?channel=shop&locale=pl-PL"
    Then the response field "offer" has 0 items
    When I send a "GET" request to "/catalog/v1/offer?channel=web&locale=de-DE"
    Then the response field "offer" has 0 items
    When I send a "GET" request to "/catalog/v1/offer?channel=web&locale=pl-PL&validAt=2026-11-30T23:59:59%2B00:00"
    Then the response field "offer" has 0 items

  Scenario: The offer is now unless asked about another moment
    Given the entry "c0ffee00-0000-4000-8000-000000000002" is drafted with:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-200"}], "channels": ["web"], "validFrom": "2026-12-01T11:00:00+00:00"}
      """
    And the entry "c0ffee00-0000-4000-8000-000000000002" is published
    When I send a "GET" request to "/catalog/v1/offer?channel=web&locale=pl-PL"
    Then the response field "offer" has 1 items
    And the response field "offer.0.entryId" is the text "c0ffee00-0000-4000-8000-000000000001"
    When I send a "GET" request to "/catalog/v1/offer?channel=web&locale=pl-PL&validAt=2026-12-01T11:00:00%2B00:00"
    Then the response field "offer" has 2 items
    And the response field "offer.1.entryId" is the text "c0ffee00-0000-4000-8000-000000000002"

  Scenario: A withdrawn entry is offered until its withdrawal
    Given the entry "c0ffee00-0000-4000-8000-000000000001" is withdrawn from "2027-06-01T00:00:00+00:00"
    When I send a "GET" request to "/catalog/v1/offer?channel=web&locale=pl-PL&validAt=2027-05-31T23:59:59%2B00:00"
    Then the response field "offer" has 1 items
    When I send a "GET" request to "/catalog/v1/offer?channel=web&locale=pl-PL&validAt=2027-06-01T00:00:00%2B00:00"
    Then the response field "offer" has 0 items

  Scenario Outline: An offer asked about without what it needs: <case>
    When I send a "GET" request to "<path>"
    Then the response is a 400 "malformed-request" problem saying:
      """
      <detail>
      """

    Examples:
      | case                  | path                                          | detail                                                       |
      | no channel            | /catalog/v1/offer?locale=pl-PL                | channel is required                                          |
      | no locale             | /catalog/v1/offer?channel=web                 | locale is required                                           |
      | a channel out of form | /catalog/v1/offer?channel=Web&locale=pl-PL    | "Web" is not a channel: lowercase words joined by hyphens    |
