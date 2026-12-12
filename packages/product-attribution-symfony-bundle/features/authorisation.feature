Feature: Who may use Product attribution's API
  Every request carries an access token; what its caller may do comes from its account in Access, as Product
  attribution knows it from Access's public events. Every permission of Product attribution is held everywhere: a
  viewer reads links, an editor or an administrator adds and ends them.

  Background:
    Given Party registered the organization "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"
    And Product published the product type "pen-p100" from "2026-11-01T00:00:00+00:00"
    And the link "a1b2c3d4-0000-4000-8000-000000000001" is added with:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "manufacturer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """

  Scenario: A request without an access token is unauthenticated
    Given I send requests without an access token
    When I send a "GET" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001"
    Then the response is a 401 "about:blank" problem
    And the response header "WWW-Authenticate" is "Bearer"

  Scenario: An access token that cannot be validated is refused
    Given I send requests with a forged access token
    When I send a "GET" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001"
    Then the access token is refused as invalid

  Scenario: An account Product attribution does not know yet is told so, and let in once Access told it of it
    Given I am "jan"
    When I send a "GET" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001"
    Then the response is a 403 "account-not-known" problem
    Given "jan" is an active account
    And "jan" holds "product-attribution.view"
    When I send a "GET" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001"
    Then the response status is 200

  Scenario: A suspended account holds nothing
    Given "jan" is an active account
    And "jan" holds "product-attribution.view"
    And "jan" is suspended
    And I am "jan"
    When I send a "GET" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001"
    Then the response is a 403 "about:blank" problem

  Scenario: A viewer reads links, and links nothing
    Given "jan" is an active account
    And "jan" holds "product-attribution.view"
    And I am "jan"
    When I send a "GET" request to "/product-attribution/v1/products/pen-p100/parties"
    Then the response status is 200
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000002" with body:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "importer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    Then the response is a 403 "about:blank" problem
    And Product attribution recorded 0 events for the link "a1b2c3d4-0000-4000-8000-000000000002"

  Scenario: Whoever links reads and links
    Given "ola" is an active account
    And "ola" holds "product-attribution.view, product-attribution.link"
    And I am "ola"
    When I send a "PUT" request to "/product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000002" with body:
      """
      {"product": {"type": "TEXT", "value": "pen-p100"}, "role": "importer", "party": "6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10"}
      """
    Then the response status is 201

  Scenario Outline: Every operation needs its own permission: <method> <path>
    Given "jan" is an active account
    And "jan" holds "<every other permission>"
    And I am "jan"
    When I send a "<method>" request to "<path>"
    Then the response is a 403 "about:blank" problem

    Examples:
      | method | path                                                                         | every other permission   |
      | GET    | /product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001             | product-attribution.link |
      | GET    | /product-attribution/v1/products/pen-p100/parties                            | product-attribution.link |
      | GET    | /product-attribution/v1/products/pen-p100/components/parties                 | product-attribution.link |
      | GET    | /product-attribution/v1/parties/6f1c2a64-3b1d-4c55-9a0e-2a4f8b7c9d10/products | product-attribution.link |
      | PUT    | /product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000002             | product-attribution.view |
      | PUT    | /product-attribution/v1/links/a1b2c3d4-0000-4000-8000-000000000001/end         | product-attribution.view |
