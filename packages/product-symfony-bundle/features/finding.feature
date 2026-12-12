Feature: Finding definitions
  Definitions are found by what is valid at a moment, now unless asked: of a kind, by a part of their name.

  Background:
    Given the product type "pen-p100" is published from "2026-11-01T00:00:00+00:00"
    And the product type "pencil-h2" is published from "2026-11-01T00:00:00+00:00"
    And the package type "office-kit" is drafted with:
      """
      {
        "kind": "PACKAGE_TYPE",
        "id": {"type": "TEXT", "value": "office-kit"},
        "name": "Office kit with a pen",
        "description": "",
        "metadata": [],
        "applicability": {"type": "alwaysTrue"},
        "trackingStrategy": "IDENTICAL",
        "productSets": [{"name": "pens", "products": [{"type": "TEXT", "value": "pen-p100"}]}],
        "selectionRules": [{"type": "isSubsetOf", "set": "pens", "min": 1, "max": 1}]
      }
      """
    And I send a "POST" request to "/product/v1/definitions/office-kit/versions" with body:
      """
      {"validFrom": "2027-01-01T00:00:00+00:00"}
      """

  Scenario: Definitions valid now, ordered by name
    When I send a "GET" request to "/product/v1/definitions"
    Then the response status is 200
    And the response body is:
      """
      {"definitions": [
        {"productId": "pen-p100", "kind": "PRODUCT_TYPE", "name": "pen-p100", "versionNumber": 1, "validFrom": "2026-11-01T00:00:00.000000+00:00", "validTo": null},
        {"productId": "pencil-h2", "kind": "PRODUCT_TYPE", "name": "pencil-h2", "versionNumber": 1, "validFrom": "2026-11-01T00:00:00.000000+00:00", "validTo": null}
      ]}
      """

  Scenario: Definitions valid at a moment, of a kind, by a part of their name
    When I send a "GET" request to "/product/v1/definitions?validAt=2027-01-01T00:00:00%2B00:00&kind=PACKAGE_TYPE"
    Then the response field "definitions.0.productId" is the text "office-kit"
    And the response field "definitions" has 1 items
    When I send a "GET" request to "/product/v1/definitions?validAt=2027-01-01T00:00:00%2B00:00&name=PEN"
    Then the response field "definitions" has 3 items
    And the response field "definitions.0.productId" is the text "office-kit"
    And the response field "definitions.1.productId" is the text "pen-p100"
    And the response field "definitions.2.productId" is the text "pencil-h2"
    When I send a "GET" request to "/product/v1/definitions?validAt=2027-01-01T00:00:00%2B00:00&limit=1"
    Then the response field "definitions.0.productId" is the text "office-kit"
    And the response field "definitions" has 1 items

  Scenario Outline: A query that cannot be read is malformed: <case>
    When I send a "GET" request to "/product/v1/definitions?<query>"
    Then the response is a 400 "malformed-request" problem saying "<detail>"

    Examples:
      | case           | query                    | detail                                                   |
      | an unknown kind | kind=SERVICE_TYPE       | Unknown kind SERVICE_TYPE; the kinds are PRODUCT_TYPE, PACKAGE_TYPE |
      | a limit of 0    | limit=0                  | limit must be a whole number from 1 to 100               |
      | a limit too big | limit=101                | limit must be a whole number from 1 to 100               |
      | no offset       | validAt=2027-01-01T00:00 | validAt must be a moment with its offset, for example 2026-12-01T10:00:00+00:00 |
