Feature: Who may use Catalog's API
  Every request carries an access token; what its caller may do comes from its account in Access, as Catalog knows it
  from Access's public events. Every permission of Catalog is held everywhere: a viewer reads entries, the offer and its
  search, category trees and what Catalog tells of a product; an editor drafts and revises entries; an administrator
  publishes and withdraws them and revises the category tree of a channel.

  Background:
    Given Product published the product type "pen-p100" from "2026-11-01T00:00:00+00:00"
    And the entry "c0ffee00-0000-4000-8000-000000000001" is drafted with:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100"}], "channels": ["web"]}
      """

  Scenario: A request without an access token is unauthenticated
    Given I send requests without an access token
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001"
    Then the response is a 401 "about:blank" problem
    And the response header "WWW-Authenticate" is "Bearer"

  Scenario: An access token that cannot be validated is refused
    Given I send requests with a forged access token
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001"
    Then the access token is refused as invalid

  Scenario: An account Catalog does not know yet is told so, and let in once Access told it of it
    Given I am "jan"
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001"
    Then the response is a 403 "account-not-known" problem
    Given "jan" is an active account
    And "jan" holds "catalog.view"
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001"
    Then the response status is 200

  Scenario: A suspended account holds nothing
    Given "jan" is an active account
    And "jan" holds "catalog.view"
    And "jan" is suspended
    And I am "jan"
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001"
    Then the response is a 403 "about:blank" problem

  Scenario: A viewer reads entries and the offer, and changes nothing
    Given "jan" is an active account
    And "jan" holds "catalog.view"
    And I am "jan"
    When I send a "GET" request to "/catalog/v1/offer?channel=web&locale=pl-PL"
    Then the response status is 200
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000002" with body:
      """
      {"product": "pen-p100"}
      """
    Then the response is a 403 "about:blank" problem
    And Catalog recorded 0 events for the entry "c0ffee00-0000-4000-8000-000000000002"

  Scenario: An editor drafts and revises entries, and publishes none
    Given "ola" is an active account
    And "ola" holds "catalog.view, catalog.edit"
    And I am "ola"
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000002" with body:
      """
      {"product": "pen-p100", "texts": [{"locale": "pl-PL", "name": "Długopis P-100"}], "channels": ["web"]}
      """
    Then the response status is 201
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000002/publication"
    Then the response is a 403 "about:blank" problem
    And Catalog recorded 1 events for the entry "c0ffee00-0000-4000-8000-000000000002"

  Scenario: An administrator publishes and withdraws entries
    Given "ewa" is an active account
    And "ewa" holds "catalog.publish"
    And I am "ewa"
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/publication"
    Then the response status is 204
    When I send a "PUT" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/withdrawal" with body:
      """
      {"withdrawnFrom": "2027-06-01T00:00:00+00:00"}
      """
    Then the response status is 204

  Scenario Outline: Every operation needs its own permission: <method> <path>
    Given "jan" is an active account
    And "jan" holds "<every other permission>"
    And I am "jan"
    When I send a "<method>" request to "<path>"
    Then the response is a 403 "about:blank" problem

    Examples:
      | method | path                                                                  | every other permission       |
      | GET    | /catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001              | catalog.edit, catalog.publish |
      | GET    | /catalog/v1/products/pen-p100/entries                                 | catalog.edit, catalog.publish |
      | GET    | /catalog/v1/offer?channel=web&locale=pl-PL                            | catalog.edit, catalog.publish |
      | PUT    | /catalog/v1/entries/c0ffee00-0000-4000-8000-000000000002              | catalog.view, catalog.publish |
      | PUT    | /catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/publication  | catalog.view, catalog.edit    |
      | PUT    | /catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/withdrawal   | catalog.view, catalog.edit    |

  Scenario: A viewer reads category trees, searches the offer and reads what Catalog tells of a product, and revises no tree
    Given the category tree of "web" is:
      """
      [{"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra"}]}]
      """
    And "jan" is an active account
    And "jan" holds "catalog.view"
    And I am "jan"
    When I send a "GET" request to "/catalog/v1/category-trees/web"
    Then the response status is 200
    When I send a "GET" request to "/catalog/v1/categories?channel=web&locale=pl-PL"
    Then the response status is 200
    When I send a "POST" request to "/catalog/v1/offer/search" with body:
      """
      {"channel": "web", "locale": "pl-PL", "text": "długopis"}
      """
    Then the response status is 200
    When I send a "GET" request to "/catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/completeness?channel=web"
    Then the response status is 200
    When I send a "GET" request to "/catalog/v1/incomplete-entries?channel=web"
    Then the response status is 200
    When I send a "GET" request to "/catalog/v1/products/pen-p100/related-offers?channel=web&locale=pl-PL"
    Then the response status is 200
    When I send a "GET" request to "/catalog/v1/products/pen-p100/parties"
    Then the response status is 200
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {"basedOn": 1, "categories": []}
      """
    Then the response is a 403 "about:blank" problem

  Scenario: An editor revises no category tree, an administrator does
    Given "ola" is an active account
    And "ola" holds "catalog.view, catalog.edit"
    And I am "ola"
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {"basedOn": null, "categories": [{"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra"}]}]}
      """
    Then the response is a 403 "about:blank" problem
    Given "anna" is an active account
    And "anna" holds "catalog.view, catalog.publish"
    And I am "anna"
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {"basedOn": null, "categories": [{"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra"}]}]}
      """
    Then the response status is 201

  Scenario Outline: Reading what Catalog tells without an access token is unauthenticated
    Given I send requests without an access token
    When I send a "<method>" request to "<path>"
    Then the response is a 401 "about:blank" problem

    Examples:
      | method | path                                                                                |
      | GET    | /catalog/v1/category-trees/web                                                      |
      | GET    | /catalog/v1/categories?channel=web&locale=pl-PL                                     |
      | POST   | /catalog/v1/offer/search                                                            |
      | GET    | /catalog/v1/entries/c0ffee00-0000-4000-8000-000000000001/completeness?channel=web   |
      | GET    | /catalog/v1/incomplete-entries?channel=web                                          |
      | GET    | /catalog/v1/products/pen-p100/related-offers?channel=web&locale=pl-PL               |
      | GET    | /catalog/v1/products/pen-p100/parties                                               |
      | PUT    | /catalog/v1/category-trees/web                                                      |
