Feature: The graph of a product's relationships
  What a product consists of, which assemblies use it and its other relationships, at a moment (validAt, now unless
  given; the scenarios' now is 2026-12-01T10:00:00Z).

  Background:
    Given the product type "pen-p100" is published from "2026-11-01T00:00:00+00:00"
    And the product type "barrel-b2" is published from "2026-11-01T00:00:00+00:00"
    And the product type "clip-c3" is published from "2026-11-01T00:00:00+00:00"
    And the product type "pencil-h2" is published from "2026-11-01T00:00:00+00:00"
    And the relationship "aaaaaaaa-0000-4000-8000-000000000001" is added with:
      """
      {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "barrel-b2"},
       "quantity": {"amount": "2", "unit": {"symbol": "pcs", "name": "pieces"}}, "validFrom": "2026-11-15T00:00:00+00:00"}
      """
    And the relationship "aaaaaaaa-0000-4000-8000-000000000002" is added with:
      """
      {"from": {"type": "TEXT", "value": "barrel-b2"}, "type": "CONSISTS_OF", "to": {"type": "TEXT", "value": "clip-c3"},
       "quantity": {"amount": "3", "unit": {"symbol": "pcs", "name": "pieces"}}}
      """
    And the relationship "aaaaaaaa-0000-4000-8000-000000000003" is added with:
      """
      {"from": {"type": "TEXT", "value": "pen-p100"}, "type": "SUBSTITUTED_BY", "to": {"type": "TEXT", "value": "pencil-h2"}}
      """

  Scenario: A product's direct components, then every level down
    When I send a "GET" request to "/product/v1/definitions/pen-p100/components"
    Then the response status is 200
    And the response body is:
      """
      {"components": [
        {"component": {"type": "TEXT", "value": "barrel-b2"}, "assembly": {"type": "TEXT", "value": "pen-p100"}, "level": 1,
         "quantity": {"amount": "2", "unit": {"symbol": "pcs", "name": "pieces"}},
         "totalQuantity": {"amount": "2", "unit": {"symbol": "pcs", "name": "pieces"}}}
      ]}
      """
    When I send a "GET" request to "/product/v1/definitions/pen-p100/components?exploded=true"
    Then the response field "components" has 2 items
    And the response field "components.1.component.value" is the text "clip-c3"
    And the response field "components.1.assembly.value" is the text "barrel-b2"
    And the response field "components.1.level" is "2"
    And the response field "components.1.totalQuantity.amount" is the text "6"
    When I send a "GET" request to "/product/v1/definitions/pen-p100/components?exploded=false"
    Then the response field "components" has 1 items

  Scenario: The components at a moment before a composition held
    When I send a "GET" request to "/product/v1/definitions/pen-p100/components?validAt=2026-11-14T23:59:59%2B00:00"
    Then the response status is 200
    And the response field "components" is:
      """
      []
      """

  Scenario: The assemblies using a product, directly, then up to the top
    When I send a "GET" request to "/product/v1/definitions/clip-c3/where-used"
    Then the response status is 200
    And the response field "assemblies" has 1 items
    And the response field "assemblies.0.assembly.value" is the text "barrel-b2"
    And the response field "assemblies.0.quantity.amount" is the text "3"
    When I send a "GET" request to "/product/v1/definitions/clip-c3/where-used?transitive=true"
    Then the response field "assemblies" has 2 items
    And the response field "assemblies.1.assembly.value" is the text "pen-p100"
    And the response field "assemblies.1.level" is "2"
    When I send a "GET" request to "/product/v1/definitions/clip-c3/where-used?transitive=true&validAt=2026-11-14T00:00:00%2B00:00"
    Then the response field "assemblies" has 1 items

  Scenario: A product's relationships, of a type when given
    When I send a "GET" request to "/product/v1/definitions/pen-p100/related"
    Then the response status is 200
    And the response field "relationships" has 2 items
    When I send a "GET" request to "/product/v1/definitions/pen-p100/related?type=SUBSTITUTED_BY"
    Then the response field "relationships" has 1 items
    And the response field "relationships.0.relationshipId" is the text "aaaaaaaa-0000-4000-8000-000000000003"
    And the response field "relationships.0.to.value" is the text "pencil-h2"
    When I send a "GET" request to "/product/v1/definitions/pencil-h2/related"
    Then the response field "relationships" is:
      """
      []
      """

  Scenario Outline: A query that cannot be read is malformed: <path>
    When I send a "GET" request to "<path>"
    Then the response is a 400 "malformed-request" problem saying "<detail>"

    Examples:
      | path                                                       | detail                                                                                                                                                               |
      | /product/v1/definitions/pen-p100/components?exploded=yes   | exploded must be true or false                                                                                                                                       |
      | /product/v1/definitions/pen-p100/where-used?transitive=1   | transitive must be true or false                                                                                                                                     |
      | /product/v1/definitions/pen-p100/related?type=PART_OF      | Unknown type of a relationship PART_OF; it is one of UPGRADABLE_TO, SUBSTITUTED_BY, REPLACED_BY, COMPLEMENTED_BY, COMPATIBLE_WITH, INCOMPATIBLE_WITH, CONSISTS_OF, SPARE_PART_FOR, ACCESSORY_FOR |
      | /product/v1/definitions/pen-p100/related?validAt=tomorrow  | validAt must be a moment with its offset, for example 2026-12-01T10:00:00+00:00                                                                                     |

  Scenario Outline: The graph of a definition never defined is not found: <path>
    When I send a "GET" request to "<path>"
    Then the response is a 404 "not-found" problem saying "Definition eraser-e1 does not exist"

    Examples:
      | path                                          |
      | /product/v1/definitions/eraser-e1/components  |
      | /product/v1/definitions/eraser-e1/where-used  |
      | /product/v1/definitions/eraser-e1/related     |
