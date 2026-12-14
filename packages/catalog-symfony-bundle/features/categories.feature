Feature: Category trees of channels
  Every channel has its own category tree, Catalog's own. A revision replaces the whole tree and names the version it
  is based on, so that a revision made from a tree read before another one is refused rather than undoing it. A channel
  shows a category while it and its ancestors are valid.

  Background:
    Given "anna" is an active account
    And "anna" holds "catalog.view, catalog.publish"
    And I am "anna"

  Scenario: The first tree of a channel is its version 1
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {
        "basedOn": null,
        "categories": [
          {"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra i długopisy"}], "validFrom": "2026-12-01T00:00:00+01:00"},
          {"id": "ballpoint-pens", "parent": "pens", "names": [{"locale": "pl-PL", "name": "Długopisy"}, {"locale": "de-DE", "name": "Kugelschreiber"}]}
        ]
      }
      """
    Then the response status is 201
    And the response body is:
      """
      {
        "channel": "web",
        "version": 1,
        "categories": [
          {
            "id": "ballpoint-pens",
            "parent": "pens",
            "names": [{"locale": "de-DE", "name": "Kugelschreiber"}, {"locale": "pl-PL", "name": "Długopisy"}],
            "validFrom": null,
            "validTo": null
          },
          {
            "id": "pens",
            "parent": null,
            "names": [{"locale": "pl-PL", "name": "Pióra i długopisy"}],
            "validFrom": "2026-11-30T23:00:00.000000+00:00",
            "validTo": null
          }
        ]
      }
      """
    When I send a "GET" request to "/catalog/v1/category-trees/web"
    Then the response status is 200
    And the response field "version" is "1"
    And the response field "categories" has 2 items

  Scenario: A revision based on the version read replaces the whole tree
    Given the category tree of "web" is:
      """
      [{"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra"}]}]
      """
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {"basedOn": 1, "categories": [{"id": "notebooks", "names": [{"locale": "pl-PL", "name": "Zeszyty"}]}]}
      """
    Then the response status is 200
    And the response field "version" is "2"
    And the response field "categories" is:
      """
      [{"id": "notebooks", "parent": null, "names": [{"locale": "pl-PL", "name": "Zeszyty"}], "validFrom": null, "validTo": null}]
      """

  Scenario: A revision based on a version another revision followed is a conflict
    Given the category tree of "web" is:
      """
      [{"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra"}]}]
      """
    And the category tree of "web" is:
      """
      [{"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra i długopisy"}]}]
      """
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {"basedOn": 1, "categories": [{"id": "notebooks", "names": [{"locale": "pl-PL", "name": "Zeszyty"}]}]}
      """
    Then the response is a 409 "conflict" problem saying "The category tree of web was revised meanwhile: read it again"
    When I send a "GET" request to "/catalog/v1/category-trees/web"
    Then the response field "version" is "2"
    And the response field "categories.0.id" is the text "pens"

  Scenario: A repeated revision whose answer was lost is answered alike, though the version it names is behind
    Given the category tree of "web" is:
      """
      [{"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra"}]}]
      """
    And the category tree of "web" is:
      """
      [{"id": "notebooks", "names": [{"locale": "pl-PL", "name": "Zeszyty"}]}]
      """
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {"basedOn": 1, "categories": [{"id": "notebooks", "names": [{"locale": "pl-PL", "name": "Zeszyty"}]}]}
      """
    Then the response status is 200
    And the response field "version" is "2"

  Scenario: A first tree based on a version, as if it had one, is a conflict
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {"basedOn": 3, "categories": []}
      """
    Then the response is a 409 "conflict" problem saying "The category tree of web was revised meanwhile: read it again"
    When I send a "GET" request to "/catalog/v1/category-trees/web"
    Then the response is a 404 "not-found" problem saying "Channel web has no category tree"

  Scenario: The same tree again records nothing
    Given the category tree of "web" is:
      """
      [{"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra"}], "validTo": "2027-01-31T23:59:59+00:00"}]
      """
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {"basedOn": 1, "categories": [{"id": "pens", "parent": null, "names": [{"locale": "pl-PL", "name": "Pióra"}], "validTo": "2027-02-01T00:59:59+01:00"}]}
      """
    Then the response status is 200
    And the response field "version" is "1"

  Scenario: A tree breaking a rule of trees is refused
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {"basedOn": null, "categories": [{"id": "ballpoint-pens", "parent": "pens", "names": [{"locale": "pl-PL", "name": "Długopisy"}]}]}
      """
    Then the response is a 422 "refused" problem saying "The parent pens of category ballpoint-pens is not in the tree"
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {
        "basedOn": null,
        "categories": [
          {"id": "pens", "parent": "ballpoint-pens", "names": [{"locale": "pl-PL", "name": "Pióra"}]},
          {"id": "ballpoint-pens", "parent": "pens", "names": [{"locale": "pl-PL", "name": "Długopisy"}]}
        ]
      }
      """
    Then the response is a 422 "refused" problem saying "Category pens is its own ancestor"

  Scenario: A category named twice in one locale is not accepted
    When I send a "PUT" request to "/catalog/v1/category-trees/web" with body:
      """
      {"basedOn": null, "categories": [{"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra"}, {"locale": "pl-PL", "name": "Długopisy"}]}]}
      """
    Then the response is a 422 "invalid-value" problem saying "Category pens is named in pl-PL twice; a category has one name per locale"

  Scenario Outline: A tree whose values are not of their form cannot be read
    When I send a "PUT" request to "<path>" with body:
      """
      <body>
      """
    Then the response is a 400 "malformed-request" problem saying:
      """
      <detail>
      """

    Examples:
      | path                                 | body                                                                                     | detail                                                            |
      | /catalog/v1/category-trees/Web%20Shop | {"basedOn": null, "categories": []}                                                       | "Web Shop" is not a channel: lowercase words joined by hyphens    |
      | /catalog/v1/category-trees/web        | {"categories": []}                                                                        | basedOn is required                                               |
      | /catalog/v1/category-trees/web        | {"basedOn": null, "categories": [{"id": "Pens", "names": [{"locale": "pl", "name": "P"}]}]} | "Pens" is not a category id: lowercase words joined by hyphens    |

  Scenario: A channel shows the categories valid at a moment, whose ancestors are valid then, named in a locale
    Given the category tree of "web" is:
      """
      [
        {"id": "pens", "names": [{"locale": "pl-PL", "name": "Pióra"}, {"locale": "en-GB", "name": "Pens"}]},
        {"id": "ballpoint-pens", "parent": "pens", "names": [{"locale": "pl-PL", "name": "Długopisy"}]},
        {"id": "winter-sale", "names": [{"locale": "pl-PL", "name": "Zimowa wyprzedaż"}], "validTo": "2027-02-28T23:59:59+00:00"},
        {"id": "sale-pens", "parent": "winter-sale", "names": [{"locale": "pl-PL", "name": "Pióra w promocji"}]}
      ]
      """
    When I send a "GET" request to "/catalog/v1/categories?channel=web&locale=en-GB&validAt=2027-01-15T00:00:00%2B00:00"
    Then the response status is 200
    And the response field "categories" has 4 items
    And the response field "categories.0" is:
      """
      {"id": "pens", "parent": null, "name": "Pens"}
      """
    When I send a "GET" request to "/catalog/v1/categories?channel=web&locale=pl-PL&validAt=2027-03-01T00:00:00%2B00:00"
    Then the response body is:
      """
      {
        "categories": [
          {"id": "pens", "parent": null, "name": "Pióra"},
          {"id": "ballpoint-pens", "parent": "pens", "name": "Długopisy"}
        ]
      }
      """
