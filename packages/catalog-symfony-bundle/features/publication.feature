Feature: Publishing and withdrawing entries
  A draft is published once, with at least one channel and one text, and offered from then on in its channels during
  its validity. It is withdrawn from a business date, possibly ahead, and stays withdrawn. A definition Product
  withdraws withdraws its entries from the same moment.

  Background:
    Given Product published the product type "pen-p100" from "2026-11-01T00:00:00+00:00"
    And the entry "c0ffee00-0000-4000-8000-000000000001" is drafted with:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100"}], "channels": ["web"]}
      """

  Scenario: A draft is published once
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/publication"
    Then the response status is 204
    And Catalog recorded 2 events for the entry "c0ffee00-0000-4000-8000-000000000001"
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001"
    Then the response field "status" is the text "published"
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/publication"
    Then the response status is 204
    And Catalog recorded 2 events for the entry "c0ffee00-0000-4000-8000-000000000001"

  Scenario: A draft without a channel or a text is not published
    Given the entry "c0ffee00-0000-4000-8000-000000000002" is drafted with:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100"}]}
      """
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000002/publication"
    Then the response is a 422 "refused" problem saying "Entry c0ffee00-0000-4000-8000-000000000002 needs at least one channel and one text to be published"

  Scenario: A published entry keeps a channel and a text
    Given the entry "c0ffee00-0000-4000-8000-000000000001" is published
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100"}]}
      """
    Then the response is a 422 "refused" problem saying "Published entry c0ffee00-0000-4000-8000-000000000001 keeps at least one channel and one text"
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100 Pro"}], "channels": ["web"]}
      """
    Then the response status is 200
    And the response field "status" is the text "published"

  Scenario: An entry is withdrawn from a business date, and stays withdrawn
    Given the entry "c0ffee00-0000-4000-8000-000000000001" is published
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/withdrawal" with body:
      """
      {"withdrawnFrom": "2027-06-01T02:00:00+02:00"}
      """
    Then the response status is 204
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001"
    Then the response field "status" is the text "withdrawn"
    And the response field "withdrawnFrom" is the text "2027-06-01T00:00:00.000000+00:00"
    And the response field "withdrawalReason" is the text "manual"
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/withdrawal" with body:
      """
      {"withdrawnFrom": "2027-01-01T00:00:00+00:00"}
      """
    Then the response status is 204
    And Catalog recorded 3 events for the entry "c0ffee00-0000-4000-8000-000000000001"
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001" with body:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100 Pro"}], "channels": ["web"]}
      """
    Then the response is a 422 "refused" problem saying "Entry c0ffee00-0000-4000-8000-000000000001 is withdrawn"

  Scenario: A withdrawn draft is not published
    Given the entry "c0ffee00-0000-4000-8000-000000000001" is withdrawn from "2026-12-01T00:00:00+00:00"
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/publication"
    Then the response is a 422 "refused" problem saying "Entry c0ffee00-0000-4000-8000-000000000001 is withdrawn"

  Scenario: A definition Product withdraws withdraws its entries from the same moment
    Given the entry "c0ffee00-0000-4000-8000-000000000001" is published
    And the entry "c0ffee00-0000-4000-8000-000000000002" is drafted with:
      """
      {"product": "pen-p100"}
      """
    When Product withdrew the product type "pen-p100" from "2027-03-01T00:00:00+00:00"
    And I send a "GET" request to "/catalog/v1/products/pen-p100/entries"
    Then the response field "entries.0.status" is the text "withdrawn"
    And the response field "entries.0.withdrawnFrom" is the text "2027-03-01T00:00:00.000000+00:00"
    And the response field "entries.0.withdrawalReason" is the text "product-withdrawn"
    And the response field "entries.1.status" is the text "withdrawn"

  Scenario: A withdrawal says from when
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/withdrawal" with body:
      """
      {}
      """
    Then the response is a 400 "malformed-request" problem saying "withdrawnFrom is required"

  Scenario Outline: An entry that does not exist is neither published nor withdrawn: <operation>
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000009/<operation>" with body:
      """
      {"withdrawnFrom": "2027-01-01T00:00:00+00:00"}
      """
    Then the response is a 404 "not-found" problem saying "Entry c0ffee00-0000-4000-8000-000000000009 does not exist"

    Examples:
      | operation   |
      | publication |
      | withdrawal  |
