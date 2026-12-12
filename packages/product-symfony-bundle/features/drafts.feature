Feature: The draft of a definition
  A definition has at most one draft, defined and redefined until it is published or discarded. The first draft
  defines the definition under the identifier the client chose, and fixes its kind.

  Scenario: The first draft defines the definition
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/draft" with the product type "pen-p100"
    Then the response status is 201
    And the response header "Location" is "/product/v1/definitions/pen-p100/draft"
    And the response body is the product type "pen-p100"
    When I send a "GET" request to "/product/v1/definitions/pen-p100/draft"
    Then the response status is 200
    And the response body is the product type "pen-p100"
    And Product recorded 1 events for "pen-p100"

  Scenario: The same draft again changes nothing
    Given the product type "pen-p100" is drafted
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/draft" with the product type "pen-p100"
    Then the response status is 200
    And the response body is the product type "pen-p100"
    And Product recorded 1 events for "pen-p100"

  Scenario: Another draft replaces the one before
    Given the product type "pen-p100" is drafted
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/draft" with the product type "pen-p100" changed to:
      """
      {"name": "Pen P-100 Gold", "metadata": []}
      """
    Then the response status is 200
    And the response field "name" is the text "Pen P-100 Gold"
    When I send a "GET" request to "/product/v1/definitions/pen-p100/draft"
    Then the response field "name" is the text "Pen P-100 Gold"
    And the response field "metadata" is "[]"
    And Product recorded 2 events for "pen-p100"

  Scenario: A package type is drafted with its sets and selection rules
    Given the product type "laptop-l14" is drafted
    And the product type "bag-b1" is drafted
    When I send a "PUT" request to "/product/v1/definitions/office-kit/draft" with body:
      """
      {
        "kind": "PACKAGE_TYPE",
        "id": {"type": "TEXT", "value": "office-kit"},
        "name": "Office kit",
        "description": "A laptop with a bag",
        "metadata": [],
        "applicability": {"type": "and", "constraints": [
          {"type": "in", "parameter": "channel", "values": ["web", "shop"]},
          {"type": "not", "constraint": {"type": "between", "parameter": "age", "min": "0", "max": "17.5"}}
        ]},
        "trackingStrategy": "IDENTICAL",
        "productSets": [
          {"name": "laptops", "products": [{"type": "TEXT", "value": "laptop-l14"}]},
          {"name": "bags", "products": [{"type": "TEXT", "value": "bag-b1"}]}
        ],
        "selectionRules": [
          {"type": "isSubsetOf", "set": "laptops", "min": 1, "max": 1},
          {"type": "ifThen", "condition": {"type": "isSubsetOf", "set": "laptops", "min": 1, "max": null}, "then": [
            {"type": "isSubsetOf", "set": "bags", "min": 0, "max": 1}
          ]}
        ]
      }
      """
    Then the response status is 201
    And the response field "selectionRules.1.condition.max" is "null"
    And the response field "applicability.constraints.1.constraint.max" is the text "17.5"

  Scenario: A definition identified by a UUID is one whatever case the UUID is written in
    When I send a "PUT" request to "/product/v1/definitions/0B1D9E3C-6F4A-4C8E-9D2B-7A5E1F3C8B60/draft" with the product type "pen-p100" changed to:
      """
      {"id": {"type": "UUID", "value": "0B1D9E3C-6F4A-4C8E-9D2B-7A5E1F3C8B60"}}
      """
    Then the response status is 201
    And the response header "Location" is "/product/v1/definitions/0b1d9e3c-6f4a-4c8e-9d2b-7a5e1f3c8b60/draft"
    And the response field "id" is:
      """
      {"type": "UUID", "value": "0b1d9e3c-6f4a-4c8e-9d2b-7a5e1f3c8b60"}
      """
    When I send a "GET" request to "/product/v1/definitions/0b1d9e3c-6f4a-4c8e-9d2b-7a5e1f3c8b60/draft"
    Then the response status is 200

  Scenario: The draft is discarded, and discarding again changes nothing
    Given the product type "pen-p100" is drafted
    When I send a "DELETE" request to "/product/v1/definitions/pen-p100/draft"
    Then the response status is 204
    When I send a "GET" request to "/product/v1/definitions/pen-p100/draft"
    Then the response is a 404 "not-found" problem saying "Definition pen-p100 has no draft"
    When I send a "DELETE" request to "/product/v1/definitions/pen-p100/draft"
    Then the response status is 204
    And Product recorded 2 events for "pen-p100"

  Scenario: A definition never defined has no draft to read or discard
    When I send a "GET" request to "/product/v1/definitions/pen-p100/draft"
    Then the response is a 404 "not-found" problem saying "Definition pen-p100 does not exist"
    When I send a "DELETE" request to "/product/v1/definitions/pen-p100/draft"
    Then the response is a 404 "not-found" problem saying "Definition pen-p100 does not exist"

  Scenario: The kind of a definition is fixed by its first draft
    Given the product type "pen-p100" is drafted
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/draft" with body:
      """
      {
        "kind": "PACKAGE_TYPE",
        "id": {"type": "TEXT", "value": "pen-p100"},
        "name": "Pens",
        "description": "",
        "metadata": [],
        "applicability": {"type": "alwaysTrue"},
        "trackingStrategy": "IDENTICAL",
        "productSets": [{"name": "pens", "products": [{"type": "TEXT", "value": "pen-p100"}]}],
        "selectionRules": [{"type": "isSubsetOf", "set": "pens", "min": 1, "max": 1}]
      }
      """
    Then the response is a 422 "refused" problem saying "Definition pen-p100 defines a PRODUCT_TYPE; its kind cannot change."

  Scenario: The body names the definition of the path
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/draft" with the product type "pen-p200"
    Then the response is a 400 "malformed-request" problem saying "id.value must be pen-p100, the definition of the path, not pen-p200"

  Scenario Outline: A definition that cannot be read is malformed: <case>
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/draft" with the product type "pen-p100" changed to:
      """
      <changes>
      """
    Then the response is a 400 "malformed-request" problem saying "<detail>"

    Examples:
      | case                         | changes                                                                                                    | detail                                                                                                                                  |
      | an unknown kind              | {"kind": "SERVICE_TYPE"}                                                                                   | Unknown kind SERVICE_TYPE; it is one of PRODUCT_TYPE, PACKAGE_TYPE                                                                       |
      | a name that is no string     | {"name": 7}                                                                                                | name must be a string                                                                                                                   |
      | features missing             | {"features": null}                                                                                         | features is required                                                                                                                    |
      | a feature without mandatory  | {"features": [{"name": "colour", "constraint": {"type": "REGEX", "pattern": "^[a-z]+$"}}]}                 | features[0].mandatory is required                                                                                                       |
      | an unknown constraint        | {"features": [{"name": "colour", "mandatory": true, "constraint": {"type": "COLOUR"}}]}                    | Unknown type of a feature constraint COLOUR; it is one of ALLOWED_VALUES, NUMERIC_RANGE, DECIMAL_RANGE, REGEX, DATE_RANGE, UNCONSTRAINED |
      | a range of fractions         | {"features": [{"name": "length", "mandatory": true, "constraint": {"type": "NUMERIC_RANGE", "min": 1, "max": 2.5}}]} | features[0].constraint.max must be a whole number                                                                                      |
      | a date that is no date       | {"features": [{"name": "since", "mandatory": false, "constraint": {"type": "DATE_RANGE", "min": "2026-02-30", "max": "2026-12-31"}}]} | min must be a date such as 2026-12-01, not 2026-02-30                                                                     |
      | a date that is no day        | {"features": [{"name": "since", "mandatory": false, "constraint": {"type": "DATE_RANGE", "min": "soon", "max": "2026-12-31"}}]} | min must be a date such as 2026-12-01, not soon                                                                                       |
      | an unknown applicability     | {"applicability": {"type": "sometimes"}}                                                                   | Unknown type of an applicability constraint sometimes; it is one of alwaysTrue, equals, in, greaterThan, lessThan, between, not, and, or |
      | an unknown tracking strategy | {"trackingStrategy": "SOMETIMES"}                                                                          | Unknown trackingStrategy SOMETIMES; it is one of UNIQUE, INDIVIDUALLY_TRACKED, BATCH_TRACKED, INDIVIDUALLY_AND_BATCH_TRACKED, IDENTICAL   |
      | an unknown type of identifier | {"id": {"type": "EAN", "value": "pen-p100"}}                                                              | Unknown type of a product identifier EAN; it is one of TEXT, UUID                                                                        |

  Scenario Outline: A value Product does not accept is invalid: <case>
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/draft" with the product type "pen-p100" changed to:
      """
      <changes>
      """
    Then the response is a 422 "invalid-value" problem

    Examples:
      | case                           | changes                                                                                                            |
      | a blank name                   | {"name": ""}                                                                                                       |
      | a threshold that is no number  | {"applicability": {"type": "greaterThan", "parameter": "age", "threshold": "eighteen"}}                            |
      | a range upside down            | {"features": [{"name": "length", "mandatory": true, "constraint": {"type": "NUMERIC_RANGE", "min": 5, "max": 1}}]} |
      | a decimal with an exponent     | {"features": [{"name": "weight", "mandatory": true, "constraint": {"type": "DECIMAL_RANGE", "min": "1e3", "max": "2000"}}]} |
      | a decimal without a whole part | {"features": [{"name": "weight", "mandatory": true, "constraint": {"type": "DECIMAL_RANGE", "min": "0", "max": ".5"}}]} |
      | a threshold with an exponent   | {"applicability": {"type": "greaterThan", "parameter": "age", "threshold": "1e3"}}                                 |
