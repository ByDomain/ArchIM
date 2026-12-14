Feature: Completeness of entries
  What an entry lacks for a channel, against the requirements of completeness the deployment configures per channel.
  This deployment requires of an entry in `web` a text in pl-PL, a value of the metadata key `ean`, a place in a
  category the channel shows and a party linked to the product as its manufacturer; it requires nothing in `b2b`.

  Background:
    Given Product published the product type "pen-p100" from "2026-11-01T00:00:00+00:00"
    And Product published the product type "pen-r200" from "2026-11-01T00:00:00+00:00"
    And the category tree of "web" is:
      """
      [
        {"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra"}]},
        {"id": "winter-sale", "names": [{"locale": "pl-PL", "name": "Zimowa wyprzedaż"}], "validTo": "2027-02-28T23:59:59+00:00"}
      ]
      """
    And Product attribution linked the party "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" to the product type "pen-p100" as "manufacturer" from "2026-11-01T00:00:00+00:00"
    And the entry "c0ffee00-0000-4000-8000-000000000001" is drafted with:
      """
      {
        "product": "pen-p100",
        "texts": [{"locale": "pl-PL", "name": "Długopis P-100"}],
        "channels": ["web"],
        "metadata": [{"key": "ean", "value": "5901234123457"}],
        "categories": [{"channel": "web", "category": "pens"}]
      }
      """
    And the entry "c0ffee00-0000-4000-8000-000000000001" is published
    And the entry "c0ffee00-0000-4000-8000-000000000002" is drafted with:
      """
      {
        "product": "pen-r200",
        "texts": [{"locale": "en-GB", "name": "Pen R-200"}],
        "channels": ["web"],
        "categories": [{"channel": "web", "category": "winter-sale"}]
      }
      """
    And the entry "c0ffee00-0000-4000-8000-000000000002" is published
    And "jan" is an active account
    And "jan" holds "catalog.view"
    And I am "jan"

  Scenario: An entry meeting every requirement of a channel is complete there
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/completeness?channel=web&validAt=2027-01-15T00:00:00%2B00:00"
    Then the response status is 200
    And the response body is:
      """
      {"entryId": "c0ffee00-0000-4000-8000-000000000001", "channel": "web", "complete": true, "gaps": []}
      """

  Scenario: An entry lacks what it does not meet, and a category the channel no longer shows
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000002/completeness?channel=web&validAt=2027-01-15T00:00:00%2B00:00"
    Then the response field "gaps" is:
      """
      ["text:pl-PL", "metadata:ean", "party:manufacturer"]
      """
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000002/completeness?channel=web&validAt=2027-03-01T00:00:00%2B00:00"
    Then the response field "gaps" is:
      """
      ["text:pl-PL", "metadata:ean", "category", "category-gone:winter-sale", "party:manufacturer"]
      """

  Scenario: A channel the entry is not offered in is a gap, whatever the channel requires
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/completeness?channel=b2b&validAt=2027-01-15T00:00:00%2B00:00"
    Then the response body is:
      """
      {"entryId": "c0ffee00-0000-4000-8000-000000000001", "channel": "b2b", "complete": false, "gaps": ["channel"]}
      """

  Scenario: The entries a channel offers that lack something there
    When I send a "GET" request to "/catalog/v1/incomplete-entries?channel=web&validAt=2027-01-15T00:00:00%2B00:00"
    Then the response status is 200
    And the response body is:
      """
      {
        "channel": "web",
        "entries": [
          {"entryId": "c0ffee00-0000-4000-8000-000000000002", "channel": "web", "complete": false, "gaps": ["text:pl-PL", "metadata:ean", "party:manufacturer"]}
        ]
      }
      """

  Scenario: The completeness of an entry that does not exist is not found
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000009/completeness?channel=web"
    Then the response is a 404 "not-found" problem saying "Entry c0ffee00-0000-4000-8000-000000000009 does not exist"
