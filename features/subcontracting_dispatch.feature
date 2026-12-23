Feature: Sending deliveries to a subcontractor

  Scenario: A dispatcher sees the subcontractors a delivery can be sent to
    Given the fixtures files are loaded:
      | subcontractors.yml |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/subcontracting/subcontractors"
    Then the response status code should be 200
    # Coop C is paused: it is not offered
    And the JSON node "hydra:member" should have 1 element
    And the JSON node "hydra:member[0].name" should be equal to "Coop B"
    And the JSON node "hydra:member[0].clientSecret" should not exist

  Scenario: A dispatcher sends a delivery by selecting one of its tasks
    Given the fixtures files are loaded:
      | sylius_taxation.yml |
      | payment_methods.yml |
      | sylius_products.yml |
      | store_basic.yml |
      | package_delivery_order.yml |
      | subcontractors.yml |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/subcontracting/subcontractors/1/send" with body:
      """
      {
        "tasks": ["/api/tasks/2"]
      }
      """
    Then the response status code should be 201
    # The whole delivery is sent
    And the JSON node "tasks" should have 2 elements
    And the JSON node "tasks[0].subcontract.state" should be equal to "pending"
    And the JSON node "tasks[0].subcontract.subcontractor" should be equal to "Coop B"
    And the JSON node "tasks[1].subcontract.state" should be equal to "pending"

  Scenario: A delivery already sent can't be sent again
    Given the fixtures files are loaded:
      | sylius_taxation.yml |
      | payment_methods.yml |
      | sylius_products.yml |
      | store_basic.yml |
      | package_delivery_order.yml |
      | subcontractors.yml |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/subcontracting/subcontractors/1/send" with body:
      """
      {
        "tasks": ["/api/tasks/1"]
      }
      """
    And I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/subcontracting/subcontractors/1/send" with body:
      """
      {
        "tasks": ["/api/tasks/1"]
      }
      """
    Then the response status code should be 409
    And the JSON node "hydra:description" should be equal to "Cette livraison est déjà envoyée à un sous-traitant."

  Scenario: A paused subcontractor is refused
    Given the fixtures files are loaded:
      | sylius_taxation.yml |
      | payment_methods.yml |
      | sylius_products.yml |
      | store_basic.yml |
      | package_delivery_order.yml |
      | subcontractors.yml |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/subcontracting/subcontractors/2/send" with body:
      """
      {
        "tasks": ["/api/tasks/1"]
      }
      """
    Then the response status code should be 409
    And the JSON node "hydra:description" should be equal to "Coop C est en pause : activez-la d'abord dans les réglages de sous-traitance."

  Scenario: Only dispatchers send deliveries to a subcontractor
    Given the fixtures files are loaded:
      | sylius_taxation.yml |
      | payment_methods.yml |
      | sylius_products.yml |
      | store_basic.yml |
      | package_delivery_order.yml |
      | subcontractors.yml |
    And the user "bob" has role "ROLE_COURIER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/subcontracting/subcontractors/1/send" with body:
      """
      {
        "tasks": ["/api/tasks/1"]
      }
      """
    Then the response status code should be 403

  Scenario: A dispatcher does again a delivery that failed at a subcontractor's pickup
    Given the fixtures files are loaded:
      | sylius_taxation.yml |
      | payment_methods.yml |
      | sylius_products.yml |
      | store_basic.yml |
      | package_delivery_order.yml |
      | subcontractors.yml |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    And the subcontractor "Coop B" failed the pickup of the delivery 1
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/deliveries" with body:
      """
      {
        "store": "/api/stores/1",
        "retryOf": "/api/deliveries/1",
        "tasks": [
          {
            "type": "PICKUP",
            "address": "24, Rue de la Paix",
            "after": "tomorrow 10:00",
            "before": "tomorrow 11:00"
          },
          {
            "type": "DROPOFF",
            "address": "48, Rue de Rivoli",
            "after": "tomorrow 11:00",
            "before": "tomorrow 13:00"
          }
        ]
      }
      """
    Then the response status code should be 201
    And the delivery 1 should be done again by the delivery 2
    And scanning the dropoff label of the delivery 1 finds the dropoff of the delivery 2
    # Only once
    And I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/deliveries" with body:
      """
      {
        "store": "/api/stores/1",
        "retryOf": "/api/deliveries/1",
        "tasks": [
          {
            "type": "PICKUP",
            "address": "24, Rue de la Paix",
            "after": "tomorrow 10:00",
            "before": "tomorrow 11:00"
          },
          {
            "type": "DROPOFF",
            "address": "48, Rue de Rivoli",
            "after": "tomorrow 11:00",
            "before": "tomorrow 13:00"
          }
        ]
      }
      """
    Then the response status code should be 409
    And the JSON node "hydra:description" should be equal to "Cette livraison a déjà été refaite."

  Scenario: A delivery that didn't fail can't be done again
    Given the fixtures files are loaded:
      | sylius_taxation.yml |
      | payment_methods.yml |
      | sylius_products.yml |
      | store_basic.yml |
      | package_delivery_order.yml |
      | subcontractors.yml |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/deliveries" with body:
      """
      {
        "store": "/api/stores/1",
        "retryOf": "/api/deliveries/1",
        "tasks": [
          {
            "type": "PICKUP",
            "address": "24, Rue de la Paix",
            "after": "tomorrow 10:00",
            "before": "tomorrow 11:00"
          },
          {
            "type": "DROPOFF",
            "address": "48, Rue de Rivoli",
            "after": "tomorrow 11:00",
            "before": "tomorrow 13:00"
          }
        ]
      }
      """
    Then the response status code should be 409

  Scenario: A store can't do again a failed delivery
    Given the fixtures files are loaded:
      | sylius_taxation.yml |
      | payment_methods.yml |
      | sylius_products.yml |
      | store_basic.yml |
      | package_delivery_order.yml |
      | subcontractors.yml |
    And the user "store_1" is authenticated
    And the subcontractor "Coop B" failed the pickup of the delivery 1
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "store_1" sends a "POST" request to "/api/deliveries" with body:
      """
      {
        "store": "/api/stores/1",
        "retryOf": "/api/deliveries/1",
        "tasks": [
          {
            "type": "PICKUP",
            "address": "24, Rue de la Paix",
            "after": "tomorrow 10:00",
            "before": "tomorrow 11:00"
          },
          {
            "type": "DROPOFF",
            "address": "48, Rue de Rivoli",
            "after": "tomorrow 11:00",
            "before": "tomorrow 13:00"
          }
        ]
      }
      """
    Then the response status code should be 403
