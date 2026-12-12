Feature: Published versions of a definition
  A draft is published as the next version of its definition, valid from a moment until the next version or the
  withdrawal, exclusive. A published version never changes, and a withdrawal is final.

  Scenario: The draft is published as the first version
    Given the product type "pen-p100" is drafted
    When I send a "POST" request to "/product/v1/definitions/pen-p100/versions" with body:
      """
      {"validFrom": "2026-12-01T01:00:00+01:00"}
      """
    Then the response status is 201
    And the response header "Location" is "/product/v1/definitions/pen-p100/versions/1"
    And the response field "productId" is the text "pen-p100"
    And the response field "kind" is the text "PRODUCT_TYPE"
    And the response field "versionNumber" is "1"
    And the response field "validFrom" is the text "2026-12-01T00:00:00.000000+00:00"
    And the response field "validTo" is "null"
    And the response field "publishedAt" is the text "2026-12-01T10:00:00.000000+00:00"
    And the response field "definition.name" is the text "pen-p100"
    When I send a "GET" request to "/product/v1/definitions/pen-p100/draft"
    Then the response is a 404 "not-found" problem saying "Definition pen-p100 has no draft"

  Scenario: Every version is read, oldest first, and one by its number
    Given the product type "pen-p100" is published from "2026-12-01T00:00:00+00:00"
    And the product type "pen-p100" is drafted with:
      """
      {
        "kind": "PRODUCT_TYPE",
        "id": {"type": "TEXT", "value": "pen-p100"},
        "name": "Pen P-100 Gold",
        "description": "A ballpoint pen",
        "metadata": [],
        "applicability": {"type": "alwaysTrue"},
        "trackingStrategy": "IDENTICAL",
        "preferredUnit": {"symbol": "pcs", "name": "pieces"},
        "features": []
      }
      """
    When I send a "POST" request to "/product/v1/definitions/pen-p100/versions" with body:
      """
      {"validFrom": "2027-01-01T00:00:00+00:00"}
      """
    Then the response status is 201
    And the response header "Location" is "/product/v1/definitions/pen-p100/versions/2"
    When I send a "GET" request to "/product/v1/definitions/pen-p100/versions"
    Then the response status is 200
    And the response field "versions.0.versionNumber" is "1"
    And the response field "versions.0.validTo" is the text "2027-01-01T00:00:00.000000+00:00"
    And the response field "versions.1.versionNumber" is "2"
    And the response field "versions.1.definition.name" is the text "Pen P-100 Gold"
    When I send a "GET" request to "/product/v1/definitions/pen-p100/versions/2"
    Then the response status is 200
    And the response field "definition.features" is "[]"
    When I send a "GET" request to "/product/v1/definitions/pen-p100/versions/3"
    Then the response is a 404 "not-found" problem saying "Definition pen-p100 has no version 3"

  Scenario: The version valid at a moment is the definition then, now unless asked
    Given the product type "pen-p100" is published from "2026-11-01T00:00:00+00:00"
    And the product type "pen-p100" is drafted with:
      """
      {
        "kind": "PRODUCT_TYPE",
        "id": {"type": "TEXT", "value": "pen-p100"},
        "name": "Pen P-100 Gold",
        "description": "A ballpoint pen",
        "metadata": [],
        "applicability": {"type": "alwaysTrue"},
        "trackingStrategy": "IDENTICAL",
        "preferredUnit": {"symbol": "pcs", "name": "pieces"},
        "features": []
      }
      """
    And the product type "pen-p100" is published from "2027-01-01T00:00:00+00:00"
    When I send a "GET" request to "/product/v1/definitions/pen-p100"
    Then the response status is 200
    And the response field "versionNumber" is "1"
    When I send a "GET" request to "/product/v1/definitions/pen-p100?validAt=2027-01-01T00:00:00%2B00:00"
    Then the response field "versionNumber" is "2"
    When I send a "GET" request to "/product/v1/definitions/pen-p100?validAt=2026-10-31T23:59:59%2B00:00"
    Then the response is a 404 "not-found" problem saying "No version of definition pen-p100 is valid at 2026-10-31T23:59:59.000000+00:00"

  Scenario: A definition with a draft only has no version yet
    Given the product type "pen-p100" is drafted
    When I send a "GET" request to "/product/v1/definitions/pen-p100/versions"
    Then the response status is 200
    And the response body is:
      """
      {"versions": []}
      """
    When I send a "GET" request to "/product/v1/definitions/pen-p100"
    Then the response is a 404 "not-found" problem

  Scenario: A definition never defined has no versions
    When I send a "GET" request to "/product/v1/definitions/pen-p100/versions"
    Then the response is a 404 "not-found" problem saying "Definition pen-p100 does not exist"
    When I send a "POST" request to "/product/v1/definitions/pen-p100/versions" with body:
      """
      {"validFrom": "2026-12-01T00:00:00+00:00"}
      """
    Then the response is a 404 "not-found" problem saying "Definition pen-p100 does not exist"

  Scenario: Publishing needs a draft, so publishing twice is refused
    Given the product type "pen-p100" is published from "2026-12-01T00:00:00+00:00"
    When I send a "POST" request to "/product/v1/definitions/pen-p100/versions" with body:
      """
      {"validFrom": "2027-01-01T00:00:00+00:00"}
      """
    Then the response is a 422 "refused" problem saying "Definition pen-p100 has no draft."

  Scenario: A version starts after the latest one, which never changes
    Given the product type "pen-p100" is published from "2026-12-01T00:00:00+00:00"
    And the product type "pen-p100" is drafted
    When I send a "POST" request to "/product/v1/definitions/pen-p100/versions" with body:
      """
      {"validFrom": "2026-12-01T00:00:00+00:00"}
      """
    Then the response is a 422 "refused" problem saying "Definition pen-p100: 2026-12-01T00:00:00+00:00 is not after 2026-12-01T00:00:00+00:00, the start of its latest version; a published version is never changed."

  Scenario Outline: A moment is required and has its offset: <case>
    Given the product type "pen-p100" is drafted
    When I send a "POST" request to "/product/v1/definitions/pen-p100/versions" with body:
      """
      <body>
      """
    Then the response is a 400 "malformed-request" problem saying "<detail>"

    Examples:
      | case          | body                                 | detail                                                                             |
      | missing       | {}                                   | validFrom is required                                                              |
      | no offset     | {"validFrom": "2026-12-01T00:00:00"} | validFrom must be a moment with its offset, for example 2026-12-01T10:00:00+00:00 |

  Scenario: A withdrawn definition has no version valid from the withdrawal on, and takes no change
    Given the product type "pen-p100" is published from "2026-12-01T00:00:00+00:00"
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/withdrawal" with body:
      """
      {"withdrawnFrom": "2027-06-01T00:00:00+00:00"}
      """
    Then the response status is 204
    When I send a "GET" request to "/product/v1/definitions/pen-p100/versions/1"
    Then the response field "validTo" is the text "2027-06-01T00:00:00.000000+00:00"
    When I send a "GET" request to "/product/v1/definitions/pen-p100?validAt=2027-06-01T00:00:00%2B00:00"
    Then the response is a 404 "not-found" problem
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/draft" with the product type "pen-p100"
    Then the response is a 422 "refused" problem saying "Definition pen-p100 is withdrawn."
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/withdrawal" with body:
      """
      {"withdrawnFrom": "2027-07-01T00:00:00+00:00"}
      """
    Then the response is a 422 "refused" problem saying "Definition pen-p100 is withdrawn."

  Scenario: The same withdrawal again changes nothing
    Given the product type "pen-p100" is published from "2026-12-01T00:00:00+00:00"
    And the definition "pen-p100" is withdrawn from "2027-06-01T00:00:00+00:00"
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/withdrawal" with body:
      """
      {"withdrawnFrom": "2027-06-01T00:00:00+00:00"}
      """
    Then the response status is 204
    And Product recorded 3 events for "pen-p100"

  Scenario: Only a published definition is withdrawn
    Given the product type "pen-p100" is drafted
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/withdrawal" with body:
      """
      {"withdrawnFrom": "2027-06-01T00:00:00+00:00"}
      """
    Then the response is a 422 "refused" problem saying "Definition pen-p100 has no published version."
