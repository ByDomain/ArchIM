Feature: Orders over Ordering's API
  An order is placed under an id the client chooses, a draft of a process with its parties and the lines it starts
  with, in the shapes Ordering publishes them in. Lines are added to a draft and removed, from a confirmed order only
  with a reason. A draft is confirmed and an order cancelled. Its fulfiller, in another deployment, reports how its
  fulfillment goes over the Distributed Bus; the order follows, and its fulfiller learns of it from Ordering's public
  events.

  Background:
    Given the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" is placed with:
      """
      {
        "processId": "service-visit",
        "parties": [
          {"partySnapshot": {"partyId": "52409130-f7d0-4a67-8aa0-04b615fff7d7", "name": "Acme", "addresses": [{"type": "email", "address": {"email": "orders@acme.example"}}], "identifiers": []}, "roles": ["ORDERER", "PAYER"]},
          {"partySnapshot": {"partyId": "8d7e57ae-18dd-4799-89d3-13176aea6e0e", "name": "Service Partner", "addresses": [], "identifiers": []}, "roles": ["EXECUTOR"]}
        ],
        "lines": [
          {"id": "9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a", "productId": "coffee-machine-service", "quantity": {"amount": "2", "unit": {"symbol": "h", "name": "hours"}}, "specification": {"model": "X1"}, "parties": [], "pricing": {"type": "CalculatedPricing", "unitPrice": {"amount": "120", "currencyCode": "PLN"}, "totalPrice": {"amount": "240", "currencyCode": "PLN"}, "breakdownItems": [], "pricedAt": "2026-11-24T10:00:00+01:00"}}
        ]
      }
      """

  Scenario: A placed order is a draft, read as it was sent
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response status is 200
    And the response field "processId" is the text "service-visit"
    And the response field "status" is the text "draft"
    And the response field "issues" is "[]"
    And the response field "parties.0.roles" is:
      """
      ["ORDERER", "PAYER"]
      """
    And the response field "parties.1.partySnapshot.name" is the text "Service Partner"
    And the response field "lines.0.pricing" is:
      """
      {"type": "CalculatedPricing", "isDefinitive": true, "unitPrice": {"amount": "120.0000000000", "currencyCode": "PLN"}, "totalPrice": {"amount": "240.0000000000", "currencyCode": "PLN"}, "breakdownItems": [], "pricedAt": "2026-11-24T09:00:00.000000+00:00"}
      """
    And the response field "lines.0.specification" is:
      """
      {"model": "X1"}
      """
    And Ordering published "none"

  Scenario: The first PUT places the order and tells where it is
    When I send a "PUT" request to "/ordering/v1/orders/7c0ffee0-0000-4000-8000-000000000001" with body:
      """
      {"processId": "delivery", "parties": [{"partySnapshot": {"partyId": "52409130-f7d0-4a67-8aa0-04b615fff7d7", "name": "Acme", "addresses": [], "identifiers": []}, "roles": ["ORDERER"]}]}
      """
    Then the response status is 201
    And the response header "Location" is "/ordering/v1/orders/7c0ffee0-0000-4000-8000-000000000001"
    And the response field "lines" is "[]"

  Scenario: The same order again places nothing, its parties in any order and amounts written otherwise
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" with body:
      """
      {
        "processId": "service-visit",
        "parties": [
          {"partySnapshot": {"partyId": "8d7e57ae-18dd-4799-89d3-13176aea6e0e", "name": "Service Partner", "addresses": [], "identifiers": []}, "roles": ["EXECUTOR"]},
          {"partySnapshot": {"partyId": "52409130-f7d0-4a67-8aa0-04b615fff7d7", "name": "Acme", "addresses": [{"type": "email", "address": {"email": "orders@acme.example"}}], "identifiers": []}, "roles": ["ORDERER", "PAYER"]}
        ],
        "lines": [
          {"id": "9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a", "productId": "coffee-machine-service", "quantity": {"amount": "2", "unit": {"symbol": "h", "name": "hours"}}, "specification": {"model": "X1"}, "parties": [], "pricing": {"type": "CalculatedPricing", "unitPrice": {"amount": "120.00", "currencyCode": "PLN"}, "totalPrice": {"amount": "240", "currencyCode": "PLN"}, "breakdownItems": [], "pricedAt": "2026-11-24T09:00:00+00:00"}}
        ]
      }
      """
    Then the response status is 200
    And Ordering recorded 1 events for the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"

  Scenario: An order of another process under its id is a conflict
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" with body:
      """
      {"processId": "delivery", "parties": [{"partySnapshot": {"partyId": "52409130-f7d0-4a67-8aa0-04b615fff7d7", "name": "Acme", "addresses": [], "identifiers": []}, "roles": ["ORDERER"]}]}
      """
    Then the response is a 409 "conflict" problem saying "Order 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b is of the process service-visit; the process of an order never changes"

  Scenario: An order with other parties under its id is a conflict
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" with body:
      """
      {"processId": "service-visit", "parties": [{"partySnapshot": {"partyId": "52409130-f7d0-4a67-8aa0-04b615fff7d7", "name": "Acme", "addresses": [], "identifiers": []}, "roles": ["ORDERER"]}]}
      """
    Then the response is a 409 "conflict" problem saying "Order 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b was placed with other parties; the parties of an order never change"

  Scenario: An order sent with a line it does not hold as sent is a conflict
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" with body:
      """
      {
        "processId": "service-visit",
        "parties": [
          {"partySnapshot": {"partyId": "52409130-f7d0-4a67-8aa0-04b615fff7d7", "name": "Acme", "addresses": [{"type": "email", "address": {"email": "orders@acme.example"}}], "identifiers": []}, "roles": ["ORDERER", "PAYER"]},
          {"partySnapshot": {"partyId": "8d7e57ae-18dd-4799-89d3-13176aea6e0e", "name": "Service Partner", "addresses": [], "identifiers": []}, "roles": ["EXECUTOR"]}
        ],
        "lines": [
          {"id": "9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a", "productId": "coffee-machine-service", "quantity": {"amount": "3", "unit": {"symbol": "h", "name": "hours"}}, "specification": {"model": "X1"}, "parties": [], "pricing": {"type": "NotPricedYet"}}
        ]
      }
      """
    Then the response is a 409 "conflict" problem saying "Order 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b holds no line 9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a as sent; its lines change one by one, under their own paths"

  Scenario: Two lines of an order under one id are refused
    When I send a "PUT" request to "/ordering/v1/orders/7c0ffee0-0000-4000-8000-000000000002" with body:
      """
      {
        "processId": "delivery",
        "parties": [{"partySnapshot": {"partyId": "52409130-f7d0-4a67-8aa0-04b615fff7d7", "name": "Acme", "addresses": [], "identifiers": []}, "roles": ["ORDERER"]}],
        "lines": [
          {"id": "1e000000-0000-4000-8000-000000000001", "productId": "pen", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "NotPricedYet"}},
          {"id": "1e000000-0000-4000-8000-000000000001", "productId": "pencil", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "NotPricedYet"}}
        ]
      }
      """
    Then the response is a 422 "invalid-value" problem saying "Order line 1e000000-0000-4000-8000-000000000001 is in the order already"
    When I send a "GET" request to "/ordering/v1/orders/7c0ffee0-0000-4000-8000-000000000002"
    Then the response status is 404

  Scenario Outline: What the API cannot read is a malformed request
    When I send a "PUT" request to "/ordering/v1/orders/7c0ffee0-0000-4000-8000-000000000003" with body:
      """
      <body>
      """
    Then the response is a 400 "malformed-request" problem saying:
      """
      <detail>
      """

    Examples:
      | body                                                                                                                                                                                                                                                                                                                                                                                                                                | detail                                                                         |
      | {"parties": []}                                                                                                                                                                                                                                                                                                                                                                                                                     | processId is required                                                          |
      | {"processId": "delivery"}                                                                                                                                                                                                                                                                                                                                                                                                           | parties is required                                                            |
      | {"processId": "delivery", "parties": [{"partySnapshot": {"partyId": "p", "name": "P", "addresses": [{"type": "phone", "address": {}}], "identifiers": []}, "roles": ["ORDERER"]}]}                                                                                                                                                                                                                                                  | "phone" is not the type of an address: email, geo                              |
      | {"processId": "delivery", "parties": [], "lines": [{"id": "line-1", "productId": "pen", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "NotPricedYet"}}]}                                                                                                                                                                                         | The id of a line is a UUID, not line-1                                         |
      | {"processId": "delivery", "parties": [], "lines": [{"id": "1e000000-0000-4000-8000-000000000009", "productId": "pen", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "Free"}}]}                                                                                                                                                                   | "Free" is not the type of a pricing: NotPricedYet, CalculatedPricing, EstimatedPricing, ArbitraryPricing |
      | {"processId": "delivery", "parties": [], "lines": [{"id": "1e000000-0000-4000-8000-000000000009", "productId": "pen", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "ArbitraryPricing", "unitPrice": {"amount": "ten", "currencyCode": "PLN"}, "totalPrice": {"amount": "10", "currencyCode": "PLN"}, "reason": "Gift", "pricedAt": "2026-12-01T10:00:00+00:00"}}]} | An amount of money is a decimal number such as 1250.50, not "ten"             |
      | {"processId": "delivery", "parties": [], "lines": [{"id": "1e000000-0000-4000-8000-000000000009", "productId": "pen", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "ArbitraryPricing", "unitPrice": {"amount": "10", "currencyCode": "zł"}, "totalPrice": {"amount": "10", "currencyCode": "PLN"}, "reason": "Gift", "pricedAt": "2026-12-01T10:00:00+00:00"}}]} | A currency is its ISO 4217 code such as PLN, not "zł"                         |
      | {"processId": "delivery", "parties": [], "lines": [{"id": "1e000000-0000-4000-8000-000000000009", "productId": "pen", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "ArbitraryPricing", "unitPrice": {"amount": "10", "currencyCode": "PLN"}, "totalPrice": {"amount": "10", "currencyCode": "PLN"}, "reason": "Gift", "pricedAt": "2026-12-01 10:00"}}]}  | lines[0].pricing.pricedAt must be a moment with its offset, for example 2026-12-01T10:00:00+00:00 |

  Scenario: A role that is no upper-case name is refused by Ordering
    When I send a "PUT" request to "/ordering/v1/orders/7c0ffee0-0000-4000-8000-000000000004" with body:
      """
      {"processId": "delivery", "parties": [{"partySnapshot": {"partyId": "52409130-f7d0-4a67-8aa0-04b615fff7d7", "name": "Acme", "addresses": [], "identifiers": []}, "roles": ["orderer"]}]}
      """
    Then the response is a 422 "invalid-value" problem saying:
      """
      Role in order must be an upper-case name such as ORDERER or RECEIVER_TO, got "orderer"
      """

  Scenario: An order id that is no UUID cannot be read, and names no order to read
    When I send a "PUT" request to "/ordering/v1/orders/order-1" with body:
      """
      {"processId": "delivery", "parties": []}
      """
    Then the response is a 400 "malformed-request" problem saying "An order id is a UUID, not order-1"
    When I send a "GET" request to "/ordering/v1/orders/order-1"
    Then the response is a 404 "not-found" problem saying "Order order-1 does not exist"

  Scenario: A line is added to a draft, read by its own path, and the same line again adds nothing
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/1e000000-0000-4000-8000-000000000002" with body:
      """
      {"productId": "descaling", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "ArbitraryPricing", "unitPrice": {"amount": "0", "currencyCode": "PLN"}, "totalPrice": {"amount": "0", "currencyCode": "PLN"}, "reason": "Goodwill", "pricedAt": "2026-12-01T10:00:00+00:00"}, "reason": "Agreed on the phone"}
      """
    Then the response status is 201
    And the response header "Location" is "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/1e000000-0000-4000-8000-000000000002"
    And the response field "productId" is the text "descaling"
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/1e000000-0000-4000-8000-000000000002" with body:
      """
      {"productId": "descaling", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "ArbitraryPricing", "unitPrice": {"amount": "0", "currencyCode": "PLN"}, "totalPrice": {"amount": "0", "currencyCode": "PLN"}, "reason": "Goodwill", "pricedAt": "2026-12-01T10:00:00+00:00"}}
      """
    Then the response status is 200
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/1e000000-0000-4000-8000-000000000002"
    Then the response status is 200
    And the response field "pricing.reason" is the text "Goodwill"
    And Ordering recorded 2 events for the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"

  Scenario: A line id that is no UUID cannot be added, and names no line to read or to remove
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/line-1" with body:
      """
      {"productId": "descaling", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "NotPricedYet"}}
      """
    Then the response is a 400 "malformed-request" problem saying "A line id is a UUID, not line-1"
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/line-1"
    Then the response is a 404 "not-found" problem saying "Order 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b holds no line line-1"
    When I send a "DELETE" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/line-1"
    Then the response status is 204
    And Ordering recorded 1 events for the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"

  Scenario: Another line under a line's id is a conflict
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a" with body:
      """
      {"productId": "descaling", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "NotPricedYet"}}
      """
    Then the response is a 409 "conflict" problem saying "Order 3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b holds another line 9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a; a line is never changed, but removed and another added"

  Scenario: A line is added to a draft only
    Given the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" is confirmed
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/1e000000-0000-4000-8000-000000000002" with body:
      """
      {"productId": "descaling", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "NotPricedYet"}}
      """
    Then the response is a 422 "refused" problem saying "Cannot add lines in status: CONFIRMED"

  Scenario: A line is removed from a draft; a line the order does not hold is removed already
    When I send a "DELETE" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a"
    Then the response status is 204
    When I send a "DELETE" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/9a1e6b2c-7d4f-4e3a-8b5c-1f2e3d4c5b6a"
    Then the response status is 204
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response field "lines" is "[]"
    And Ordering recorded 2 events for the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    And Ordering published "none"

  Scenario: A line of a confirmed order is removed only with a reason, and its fulfiller learns of it
    Given the line "1e000000-0000-4000-8000-000000000002" is added to the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" with:
      """
      {"productId": "descaling", "quantity": {"amount": "1", "unit": {"symbol": "pcs", "name": "pieces"}}, "specification": {}, "parties": [], "pricing": {"type": "NotPricedYet"}}
      """
    And the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" is confirmed
    When I send a "DELETE" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/1e000000-0000-4000-8000-000000000002"
    Then the response is a 422 "invalid-value" problem saying "A line of a confirmed order is removed only with a reason"
    When I send a "DELETE" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/lines/1e000000-0000-4000-8000-000000000002?reason=Not+needed"
    Then the response status is 204
    And Ordering published "public.ordering.order_confirmed, public.ordering.order_line_removed"

  Scenario: A draft is confirmed once, and its fulfiller learns of it
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/confirmation"
    Then the response status is 204
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/confirmation"
    Then the response status is 204
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response field "status" is the text "confirmed"
    And Ordering recorded 2 events for the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    And Ordering published "public.ordering.order_confirmed"

  Scenario: An order is cancelled once, and a cancelled order is not confirmed
    Given the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" is confirmed
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/cancellation"
    Then the response status is 204
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/cancellation"
    Then the response status is 204
    And Ordering published "public.ordering.order_confirmed, public.ordering.order_cancelled"
    When I send a "PUT" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b/confirmation"
    Then the response is a 422 "refused" problem saying "Only DRAFT orders can be confirmed"

  Scenario: The order follows its fulfiller's reports until it is fulfilled
    Given the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" is confirmed
    And the fulfiller reports on the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b":
      """
      {"status": "in-progress", "issues": [{"code": "technician-late", "severity": "warning", "foundAt": "2026-12-01T09:00:00+00:00", "context": {"minutes": 30}}]}
      """
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response field "status" is the text "processing"
    And the response field "issues.0.code" is the text "technician-late"
    Given the fulfiller reports on the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b":
      """
      {"status": "completed", "issues": []}
      """
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response field "status" is the text "fulfilled"
    And the response field "issues" is "[]"

  Scenario: A failed fulfillment cancels the order with the issues its fulfiller reported
    Given the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" is confirmed
    And the fulfiller reports on the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b":
      """
      {"status": "failed", "issues": [{"code": "part-unavailable", "severity": "error", "foundAt": "2026-12-01T09:00:00+00:00", "context": {"part": "pump"}}]}
      """
    When I send a "GET" request to "/ordering/v1/orders/3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    Then the response field "status" is the text "cancelled"
    And the response field "issues" is:
      """
      [{"code": "part-unavailable", "severity": "error", "foundAt": "2026-12-01T09:00:00+00:00", "context": {"part": "pump"}}]
      """

  Scenario: Orders are found by a party at order level, its role, their process and status
    Given the order "7c0ffee0-0000-4000-8000-000000000005" is placed with:
      """
      {"processId": "delivery", "parties": [{"partySnapshot": {"partyId": "52409130-f7d0-4a67-8aa0-04b615fff7d7", "name": "Acme", "addresses": [], "identifiers": []}, "roles": ["RECEIVER"]}]}
      """
    And the order "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b" is confirmed
    When I send a "GET" request to "/ordering/v1/orders?party=52409130-f7d0-4a67-8aa0-04b615fff7d7"
    Then the response field "orders" has 2 items
    And the response field "orders.0.orderId" is the text "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    When I send a "GET" request to "/ordering/v1/orders?party=52409130-f7d0-4a67-8aa0-04b615fff7d7&role=RECEIVER"
    Then the response field "orders" has 1 items
    And the response field "orders.0.orderId" is the text "7c0ffee0-0000-4000-8000-000000000005"
    When I send a "GET" request to "/ordering/v1/orders?role=EXECUTOR"
    Then the response field "orders.0.orderId" is the text "3f8b1c9e-2a47-4d1e-9c0b-6a5f3e2d1c4b"
    When I send a "GET" request to "/ordering/v1/orders?process=delivery"
    Then the response field "orders.0.orderId" is the text "7c0ffee0-0000-4000-8000-000000000005"
    When I send a "GET" request to "/ordering/v1/orders?status=confirmed"
    Then the response field "orders" has 1 items
    And the response field "orders.0.status" is the text "confirmed"
    When I send a "GET" request to "/ordering/v1/orders?party=8d7e57ae-18dd-4799-89d3-13176aea6e0e&role=ORDERER"
    Then the response field "orders" is "[]"

  Scenario Outline: A criterion of the search not of its form cannot be read
    When I send a "GET" request to "/ordering/v1/orders?<query>"
    Then the response is a 400 "malformed-request" problem saying:
      """
      <detail>
      """

    Examples:
      | query          | detail                                                                                               |
      | status=open    | "open" is not a status of an order: draft, confirmed, pending_allocation, processing, fulfilled, closed, cancelled |
      | role=receiver  | Role in order must be an upper-case name such as ORDERER or RECEIVER_TO, got "receiver"              |
