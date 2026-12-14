Feature: What Catalog tells of a product
  The offers of products related to a product, as Product relates them, and the parties linked to a product, as
  Product attribution links them, named as Party names them; each at a moment.

  Background:
    Given Product published the product type "pen-p100" from "2026-11-01T00:00:00+00:00"
    And Product published the product type "pen-r200" from "2026-11-01T00:00:00+00:00"
    And Product published the product type "refill-r7" from "2026-11-01T00:00:00+00:00"
    And Product published the product type "case-c1" from "2026-11-01T00:00:00+00:00"
    And the entry "c0ffee00-0000-4000-8000-000000000001" is drafted with:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100"}], "channels": ["web"]}
      """
    And the entry "c0ffee00-0000-4000-8000-000000000001" is published
    And the entry "c0ffee00-0000-4000-8000-000000000002" is drafted with:
      """
      {"product": "pen-r200", "texts": [{"locale": "pl-PL", "name": "Długopis R-200"}], "channels": ["web"]}
      """
    And the entry "c0ffee00-0000-4000-8000-000000000002" is published
    And the entry "c0ffee00-0000-4000-8000-000000000003" is drafted with:
      """
      {"product": "refill-r7", "texts": [{"locale": "pl-PL", "name": "Wkład R7"}], "channels": ["web"]}
      """
    And the entry "c0ffee00-0000-4000-8000-000000000003" is published
    And "jan" is an active account
    And "jan" holds "catalog.view"
    And I am "jan"

  Scenario: A product's related offers, with the type and the direction of each relationship
    Given Product related the product type "pen-p100" to "refill-r7" as "COMPLEMENTED_BY" from "2026-11-01T00:00:00+00:00"
    And Product related the product types "pen-r200" and "pen-p100" both ways as "COMPATIBLE_WITH" from "2026-11-01T00:00:00+00:00"
    And Product related the product type "pen-p100" to "case-c1" as "ACCESSORY_FOR" from "2026-11-01T00:00:00+00:00"
    When I send a "GET" request to "/catalog/v1/products/pen-p100/related-offers?channel=web&locale=pl-PL&validAt=2027-01-15T00:00:00%2B00:00"
    Then the response status is 200
    And the response body is:
      """
      {
        "relatedOffers": [
          {
            "type": "COMPATIBLE_WITH",
            "direction": "to",
            "entryId": "c0ffee00-0000-4000-8000-000000000002",
            "product": "pen-r200",
            "name": "Długopis R-200",
            "description": "",
            "metadata": [],
            "productVersion": 1,
            "productName": "pen-r200"
          },
          {
            "type": "COMPLEMENTED_BY",
            "direction": "to",
            "entryId": "c0ffee00-0000-4000-8000-000000000003",
            "product": "refill-r7",
            "name": "Wkład R7",
            "description": "",
            "metadata": [],
            "productVersion": 1,
            "productName": "refill-r7"
          }
        ]
      }
      """
    When I send a "GET" request to "/catalog/v1/products/refill-r7/related-offers?channel=web&locale=pl-PL&validAt=2027-01-15T00:00:00%2B00:00"
    Then the response field "relatedOffers" has 1 items
    And the response field "relatedOffers.0.direction" is the text "from"
    And the response field "relatedOffers.0.product" is the text "pen-p100"

  Scenario: A relationship counts from when it is valid
    Given Product related the product type "pen-p100" to "refill-r7" as "COMPLEMENTED_BY" from "2027-02-01T00:00:00+00:00"
    When I send a "GET" request to "/catalog/v1/products/pen-p100/related-offers?channel=web&locale=pl-PL&validAt=2027-01-15T00:00:00%2B00:00"
    Then the response body is:
      """
      {"relatedOffers": []}
      """
    When I send a "GET" request to "/catalog/v1/products/pen-p100/related-offers?channel=web&locale=pl-PL&validAt=2027-02-01T00:00:00%2B00:00"
    Then the response field "relatedOffers" has 1 items

  Scenario: The parties of a product by role, named as Party names them
    Given Party registered the organisation "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" named "ACME"
    And Product attribution linked the party "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" to the product type "pen-p100" as "manufacturer" from "2026-11-01T00:00:00+00:00"
    And Product attribution linked the party "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d" to the product type "pen-p100" as "brand-owner" from "2027-02-01T00:00:00+00:00"
    When I send a "GET" request to "/catalog/v1/products/pen-p100/parties?validAt=2027-03-01T00:00:00%2B00:00"
    Then the response status is 200
    And the response body is:
      """
      {
        "parties": [
          {"role": "brand-owner", "party": "7a1d2c3b-4e5f-4a6b-8c7d-9e0f1a2b3c4d", "name": null},
          {"role": "manufacturer", "party": "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b", "name": "ACME"}
        ]
      }
      """
    When I send a "GET" request to "/catalog/v1/products/pen-p100/parties?validAt=2027-01-15T00:00:00%2B00:00"
    Then the response field "parties" has 1 items

  Scenario: A product id not of its form cannot be read
    When I send a "GET" request to "/catalog/v1/products/%20/parties"
    Then the response status is 400
