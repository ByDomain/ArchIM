Feature: Values of a product type's features
  Values are checked against the version valid at a moment: a value its feature's constraint does not take is an
  issue; a feature without a value and a name the definition has no feature of are left out.

  Background:
    Given the product type "shirt-t1" is drafted with:
      """
      {
        "kind": "PRODUCT_TYPE",
        "id": {"type": "TEXT", "value": "shirt-t1"},
        "name": "Shirt T1",
        "description": "A shirt",
        "metadata": [],
        "applicability": {"type": "alwaysTrue"},
        "trackingStrategy": "IDENTICAL",
        "preferredUnit": {"symbol": "pcs", "name": "pieces"},
        "features": [
          {"name": "colour", "mandatory": true, "constraint": {"type": "ALLOWED_VALUES", "allowedValues": ["blue", "black"]}},
          {"name": "sizes", "mandatory": false, "constraint": {"type": "ALLOWED_VALUES", "allowedValues": ["S", "M", "L"]}},
          {"name": "weight", "mandatory": false, "constraint": {"type": "NUMERIC_RANGE", "min": 100, "max": 300}}
        ]
      }
      """
    And the product type "shirt-t1" is published from "2026-11-01T00:00:00+00:00"

  Scenario: Values the features take are valid, in their canonical form
    When I send a "POST" request to "/product/v1/definitions/shirt-t1/feature-values/validation" with body:
      """
      {"values": {"colour": "blue", "sizes": ["S", "M"], "weight": 180, "collar": "round"}}
      """
    Then the response status is 200
    And the response body is:
      """
      {"productId": "shirt-t1", "versionNumber": 1, "valid": true, "issues": [], "values": {"colour": "blue", "sizes": ["S", "M"], "weight": "180"}}
      """

  Scenario: A value a feature does not take is an issue, and its feature is left out of the values
    When I send a "POST" request to "/product/v1/definitions/shirt-t1/feature-values/validation" with body:
      """
      {"values": {"colour": "red", "sizes": ["S", "XXL"], "weight": 180}}
      """
    Then the response status is 200
    And the response field "valid" is "false"
    And the response field "issues" has 2 items
    And the response field "issues.0.feature" is the text "colour"
    And the response field "issues.0.value" is the text "red"
    And the response field "issues.1.feature" is the text "sizes"
    And the response field "issues.1.value" is the text "XXL"
    And the response field "values" is:
      """
      {"weight": "180"}
      """

  Scenario: No values are valid as nothing
    When I send a "POST" request to "/product/v1/definitions/shirt-t1/feature-values/validation" with body:
      """
      {"values": {}}
      """
    Then the response status is 200
    And the response body is:
      """
      {"productId": "shirt-t1", "versionNumber": 1, "valid": true, "issues": [], "values": {}}
      """
    And the response field "values" is an empty object

  Scenario: Values are checked against the version valid at the moment asked
    When I send a "POST" request to "/product/v1/definitions/shirt-t1/feature-values/validation" with body:
      """
      {"values": {"colour": "blue"}, "validAt": "2026-10-31T23:59:59+00:00"}
      """
    Then the response is a 404 "not-found" problem saying "No version of definition shirt-t1 is valid at 2026-10-31T23:59:59.000000+00:00"

  Scenario: Only a product type has features
    Given the package type "kit-k1" is drafted with:
      """
      {
        "kind": "PACKAGE_TYPE",
        "id": {"type": "TEXT", "value": "kit-k1"},
        "name": "Kit K1",
        "description": "A kit",
        "metadata": [],
        "applicability": {"type": "alwaysTrue"},
        "trackingStrategy": "IDENTICAL",
        "productSets": [{"name": "shirts", "products": [{"type": "TEXT", "value": "shirt-t1"}]}],
        "selectionRules": [{"type": "isSubsetOf", "set": "shirts", "min": 1, "max": 1}]
      }
      """
    And the product type "kit-k1" is published from "2026-11-01T00:00:00+00:00"
    When I send a "POST" request to "/product/v1/definitions/kit-k1/feature-values/validation" with body:
      """
      {"values": {"colour": "blue"}}
      """
    Then the response is a 422 "refused" problem saying "Definition kit-k1 is a package type; only a product type has features"

  Scenario Outline: A request that cannot be read is malformed: <case>
    When I send a "POST" request to "/product/v1/definitions/shirt-t1/feature-values/validation" with body:
      """
      <body>
      """
    Then the response is a 400 "malformed-request" problem saying "<detail>"

    Examples:
      | case             | body                                              | detail                                                                          |
      | no values        | {}                                                | values is required                                                              |
      | values of a list | {"values": ["blue"]}                              | values must be an object                                                        |
      | a moment         | {"values": {}, "validAt": "2026-12-01"}           | validAt must be a moment with its offset, for example 2026-12-01T10:00:00+00:00 |
