Feature: Who may use Ordering's API
  Every request carries an access token; what its caller may do comes from its account in Access, as Ordering knows it
  from Access's public events. Every permission of Ordering is held everywhere: a viewer reads and finds orders; one
  who orders places them, adds and removes their lines, confirms and cancels them.

  Background:
    Given the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" is placed with:
      """
      {
        "processId": "delivery",
        "parties": [{"partySnapshot": {"partyId": "52409130-f7d0-4a67-8aa0-04b615fff7d7", "name": "Acme", "addresses": [], "identifiers": []}, "roles": ["ORDERER"]}],
        "lines": [{"id": "9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a", "productId": "pen", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "NotPricedYet"}}]
      }
      """

  Scenario: A request without an access token is unauthenticated
    Given I send requests without an access token
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response is a 401 "about:blank" problem
    And the response header "WWW-Authenticate" is "Bearer"

  Scenario: An access token that cannot be validated is refused
    Given I send requests with a forged access token
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the access token is refused as invalid

  Scenario: An account Ordering does not know yet is told so, and let in once Access told it of it
    Given I am "jan"
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response is a 403 "account-not-known" problem
    Given "jan" is an active account
    And "jan" holds "ordering.view"
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response status is 200

  Scenario: A suspended account holds nothing
    Given "jan" is an active account
    And "jan" holds "ordering.view"
    And "jan" is suspended
    And I am "jan"
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response is a 403 "about:blank" problem

  Scenario: A viewer reads and finds orders, and changes none
    Given "jan" is an active account
    And "jan" holds "ordering.view"
    And I am "jan"
    When I send a "GET" request to "/ordering/v1/orders?process=delivery"
    Then the response field "orders" has 1 items
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a"
    Then the response status is 200
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/confirmation"
    Then the response is a 403 "about:blank" problem
    And Ordering recorded 1 events for the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"

  Scenario: One who orders places, confirms and cancels orders
    Given "ola" is an active account
    And "ola" holds "ordering.order"
    And I am "ola"
    When I send a "PUT" request to "/ordering/v1/orders/7c0ffee0-0000-4000-8000-000000000001" with body:
      """
      {"processId": "delivery", "parties": [{"partySnapshot": {"partyId": "52409130-f7d0-4a67-8aa0-04b615fff7d7", "name": "Acme", "addresses": [], "identifiers": []}, "roles": ["ORDERER"]}]}
      """
    Then the response status is 201
    When I send a "PUT" request to "/ordering/v1/orders/7c0ffee0-0000-4000-8000-000000000001/confirmation"
    Then the response status is 204
    When I send a "PUT" request to "/ordering/v1/orders/7c0ffee0-0000-4000-8000-000000000001/cancellation"
    Then the response status is 204

  Scenario Outline: Every operation needs its own permission: <method> <path>
    Given "jan" is an active account
    And "jan" holds "<every other permission>"
    And I am "jan"
    When I send a "<method>" request to "<path>"
    Then the response is a 403 "about:blank" problem

    Examples:
      | method | path                                                                                                     | every other permission |
      | GET    | /ordering/v1/orders                                                                                      | ordering.order         |
      | GET    | /ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b                                                 | ordering.order         |
      | GET    | /ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a      | ordering.order         |
      | PUT    | /ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b                                                 | ordering.view          |
      | PUT    | /ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/1e000000-0000-4000-8000-000000000002      | ordering.view          |
      | DELETE | /ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a      | ordering.view          |
      | PUT    | /ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/confirmation                                    | ordering.view          |
      | PUT    | /ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/cancellation                                    | ordering.view          |
