Feature: Who may use Product's API
  Every request carries an access token; what its caller may do comes from its account in Access, as Product knows it
  from Access's public events. Every permission of Product is held everywhere: an editor defines drafts, an
  administrator publishes them.

  Background:
    Given the product type "pen-p100" is published from "2026-11-01T00:00:00+00:00"
    And the product type "pen-p100" is drafted

  Scenario: A request without an access token is unauthenticated
    Given I send requests without an access token
    When I send a "GET" request to "/product/v1/definitions/pen-p100"
    Then the response is a 401 "about:blank" problem
    And the response header "WWW-Authenticate" is "Bearer"

  Scenario: An access token that cannot be validated is refused
    Given I send requests with a forged access token
    When I send a "GET" request to "/product/v1/definitions/pen-p100"
    Then the access token is refused as invalid

  Scenario: An account Product does not know yet is told so, and let in once Access told Product of it
    Given I am "jan"
    When I send a "GET" request to "/product/v1/definitions/pen-p100"
    Then the response is a 403 "account-not-known" problem
    Given "jan" is an active account
    And "jan" holds "product.view"
    When I send a "GET" request to "/product/v1/definitions/pen-p100"
    Then the response status is 200

  Scenario: A suspended account holds nothing
    Given "jan" is an active account
    And "jan" holds "product.view"
    And "jan" is suspended
    And I am "jan"
    When I send a "GET" request to "/product/v1/definitions/pen-p100"
    Then the response is a 403 "about:blank" problem

  Scenario: A viewer reads definitions and their drafts, and changes nothing
    Given "jan" is an active account
    And "jan" holds "product.view"
    And I am "jan"
    When I send a "GET" request to "/product/v1/definitions/pen-p100/draft"
    Then the response status is 200
    When I send a "PUT" request to "/product/v1/definitions/pen-p100/draft" with the product type "pen-p100"
    Then the response is a 403 "about:blank" problem

  Scenario: An editor defines drafts, and an administrator publishes them
    Given "jan" is an active account
    And "jan" holds "product.view, product.define"
    And "ola" is an active account
    And "ola" holds "product.view, product.publish"
    And I am "jan"
    When I send a "PUT" request to "/product/v1/definitions/pen-p200/draft" with the product type "pen-p200"
    Then the response status is 201
    When I send a "POST" request to "/product/v1/definitions/pen-p200/versions" with body:
      """
      {"validFrom": "2026-12-01T00:00:00+00:00"}
      """
    Then the response is a 403 "about:blank" problem
    Given I am "ola"
    When I send a "POST" request to "/product/v1/definitions/pen-p200/versions" with body:
      """
      {"validFrom": "2026-12-01T00:00:00+00:00"}
      """
    Then the response status is 201

  Scenario Outline: Every operation needs its own permission: <method> <path>
    Given "jan" is an active account
    And "jan" holds "<every other permission>"
    And I am "jan"
    When I send a "<method>" request to "<path>"
    Then the response is a 403 "about:blank" problem

    Examples:
      | method | path                                          | every other permission          |
      | GET    | /product/v1/definitions                       | product.define, product.publish |
      | GET    | /product/v1/definitions/pen-p100              | product.define, product.publish |
      | GET    | /product/v1/definitions/pen-p100/versions     | product.define, product.publish |
      | GET    | /product/v1/definitions/pen-p100/versions/1   | product.define, product.publish |
      | GET    | /product/v1/definitions/pen-p100/draft        | product.define, product.publish |
      | PUT    | /product/v1/definitions/pen-p100/draft        | product.view, product.publish   |
      | DELETE | /product/v1/definitions/pen-p100/draft        | product.view, product.publish   |
      | POST   | /product/v1/definitions/pen-p100/versions     | product.view, product.define    |
      | PUT    | /product/v1/definitions/pen-p100/withdrawal   | product.view, product.define    |
      | GET    | /product/v1/definitions/pen-p100/components   | product.define, product.publish |
      | GET    | /product/v1/definitions/pen-p100/where-used   | product.define, product.publish |
      | GET    | /product/v1/definitions/pen-p100/related      | product.define, product.publish |
      | POST   | /product/v1/definitions/pen-p100/feature-values/validation | product.define, product.publish |
      | GET    | /product/v1/relationships/aaaaaaaa-0000-4000-8000-000000000001     | product.define, product.publish |
      | PUT    | /product/v1/relationships/aaaaaaaa-0000-4000-8000-000000000001     | product.view, product.publish   |
      | PUT    | /product/v1/relationships/aaaaaaaa-0000-4000-8000-000000000001/end | product.view, product.publish   |
