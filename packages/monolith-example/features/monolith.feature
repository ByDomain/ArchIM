Feature: ArchIM deployed as a monolith
  One kernel, monolith, runs Party, Product and Product attribution from their bundles, as one installation: each is
  reached at the kernel's service name, and they share its database and broker. They still tell each other only
  through the broker: a command another deployment sends Party over the Distributed Bus, the public events Party and
  Product publish, and the history they re-publish to a consumer deployed later all travel through it, to the kernel's
  own Distributed Bus consumer.

  Scenario: A party registered over the Distributed Bus and a product published are linked once the broker carried them
    When another deployment asks Party over the Distributed Bus to register the organization "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10" named "ACME sp. z o.o."
    And I send a "PUT" request to "/product/v1/definitions/pen-p100/draft" with body:
      """
      {
        "kind": "PRODUCT_TYPE",
        "id": {"type": "TEXT", "value": "pen-p100"},
        "name": "Pen P-100",
        "description": "A ballpoint pen",
        "metadata": [],
        "applicability": {"type": "alwaysTrue"},
        "trackingStrategy": "IDENTICAL",
        "preferredUnit": {"symbol": "pcs", "name": "pieces"},
        "features": []
      }
      """
    And I send a "POST" request to "/product/v1/definitions/pen-p100/versions" with body:
      """
      {"validFrom": "2026-11-01T00:00:00+00:00"}
      """
    Then the response status is 201
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001" with body:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    Then the response is a 422 "refused" problem saying "Product pen-p100 has no definition published during the link"
    When the kernel's processes have run
    And I send a "GET" request to "/party/v1/parties/6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"
    Then the response status is 200
    And the response field "names.0.name" is the text "ACME sp. z o.o."
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001" with body:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    Then the response status is 201

  Scenario: Product attribution deployed after Party and Product learns their history from its re-publication
    Given I send a "PUT" request to "/party/v1/parties/6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10" with body:
      """
      {"kind": "organization", "name": "ACME sp. z o.o."}
      """
    And I send a "PUT" request to "/product/v1/definitions/pen-p100/draft" with body:
      """
      {
        "kind": "PRODUCT_TYPE",
        "id": {"type": "TEXT", "value": "pen-p100"},
        "name": "Pen P-100",
        "description": "A ballpoint pen",
        "metadata": [],
        "applicability": {"type": "alwaysTrue"},
        "trackingStrategy": "IDENTICAL",
        "preferredUnit": {"symbol": "pcs", "name": "pieces"},
        "features": []
      }
      """
    And I send a "POST" request to "/product/v1/definitions/pen-p100/versions" with body:
      """
      {"validFrom": "2026-11-01T00:00:00+00:00"}
      """
    And the public events so far reached the broker before Product attribution was deployed
    When the kernel's processes have run
    And I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001" with body:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    Then the response is a 422 "refused" problem saying "Product pen-p100 has no definition published during the link"
    When the history of these public events is re-published to "monolith":
      """
      public.party.organization_registered
      public.product.product_type_version_published
      """
    And the kernel's processes have run
    And I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001" with body:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    Then the response status is 201
