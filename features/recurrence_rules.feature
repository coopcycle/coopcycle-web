Feature: Task recurrence rules

  Scenario: Create recurrence rule (single task)
    Given the fixtures files are loaded:
      | users.yml           |
      | stores.yml          |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules" with body:
      """
      {
        "store":"/api/stores/1",
        "rule":"FREQ=WEEKLY;",
        "name":"test rule",
        "template": {
          "@type":"Task",
          "address": {
            "streetAddress": "1, Rue de Rivoli, 75004 Paris"
          },
          "after":"11:30",
          "before":"12:00"
        }
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/RecurrenceRule",
        "@id":"/api/recurrence_rules/1",
        "@type":"RecurrenceRule",
        "store":"/api/stores/1",
        "orgName":"Acme",
        "name":"test rule",
        "rule":"FREQ=WEEKLY",
        "template":{
          "@type":"Task",
          "address": {
            "streetAddress": @string@
          },
          "after":"11:30",
          "before":"12:00"
        },
        "arbitraryPriceTemplate": null,
        "pricingRuleSet": null,
        "manualSupplements": [],
        "isCancelled":false,
        "paused":false,
        "startDate":null,
        "endDate":null
      }
      """

  Scenario: Create recurrence rule (multiple tasks)
    Given the fixtures files are loaded:
      | users.yml           |
      | stores.yml          |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules" with body:
      """
      {
        "store":"/api/stores/1",
        "rule":"FREQ=WEEKLY;",
        "template": {
          "@type":"hydra:Collection",
          "hydra:member": [
            {
              "@type":"Task",
              "address": {
                "streetAddress": "1, Rue de Rivoli, 75004 Paris",
                "telephone": "+33612345678"
              },
              "after":"11:30",
              "before":"12:00"
            },
            {
              "@type":"Task",
              "address": {
                "streetAddress": "10, Rue de Rivoli, 75004 Paris"
              },
              "after":"12:00",
              "before":"12:30"
            }
          ]
        }
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/RecurrenceRule",
        "@id":"/api/recurrence_rules/1",
        "@type":"RecurrenceRule",
        "rule":"FREQ=WEEKLY",
        "store":"/api/stores/1",
        "orgName":"Acme",
        "name":null,
        "template": {
          "@type":"hydra:Collection",
          "hydra:member": [
            {
              "@type":"Task",
              "address": {
                "streetAddress": @string@,
                "telephone": "+33612345678"
              },
              "after":"11:30",
              "before":"12:00"
            },
            {
              "@type":"Task",
              "address": {
                "streetAddress": @string@
              },
              "after":"12:00",
              "before":"12:30"
            }
          ]
        },
        "arbitraryPriceTemplate": null,
        "pricingRuleSet": null,
        "manualSupplements": [],
        "isCancelled":false,
        "paused":false,
        "startDate":null,
        "endDate":null
      }
      """

  Scenario: Create recurrence rule (arbitrary price)
    Given the fixtures files are loaded:
      | users.yml           |
      | stores.yml          |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules" with body:
      """
      {
        "store":"/api/stores/1",
        "rule":"FREQ=WEEKLY;",
        "template": {
          "@type":"hydra:Collection",
          "hydra:member": [
            {
              "@type":"Task",
              "address": {
                "streetAddress": "1, Rue de Rivoli, 75004 Paris",
                "telephone": "+33612345678"
              },
              "after":"11:30",
              "before":"12:00"
            },
            {
              "@type":"Task",
              "address": {
                "streetAddress": "10, Rue de Rivoli, 75004 Paris"
              },
              "after":"12:00",
              "before":"12:30"
            }
          ]
        },
        "arbitraryPriceTemplate": {
          "variantName":"Test product",
          "variantPrice":7200
        }
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/RecurrenceRule",
        "@id":"/api/recurrence_rules/1",
        "@type":"RecurrenceRule",
        "rule":"FREQ=WEEKLY",
        "store":"/api/stores/1",
        "orgName":"Acme",
        "name":null,
        "template": {
          "@type":"hydra:Collection",
          "hydra:member": [
            {
              "@type":"Task",
              "address": {
                "streetAddress": @string@,
                "telephone": "+33612345678"
              },
              "after":"11:30",
              "before":"12:00"
            },
            {
              "@type":"Task",
              "address": {
                "streetAddress": @string@
              },
              "after":"12:00",
              "before":"12:30"
            }
          ]
        },
        "arbitraryPriceTemplate": {
          "variantName":"Test product",
          "variantPrice":7200
        },
        "pricingRuleSet": null,
        "manualSupplements": [],
        "isCancelled":false,
        "paused":false,
        "startDate":null,
        "endDate":null
      }
      """

  Scenario: Create recurrence rule with a start and an end date
    Given the fixtures files are loaded:
      | users.yml           |
      | stores.yml          |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules" with body:
      """
      {
        "store":"/api/stores/1",
        "rule":"FREQ=WEEKLY;",
        "startDate":"2024-01-15",
        "endDate":"2024-06-30",
        "template": {
          "@type":"Task",
          "address": {
            "streetAddress": "1, Rue de Rivoli, 75004 Paris"
          },
          "after":"11:30",
          "before":"12:00"
        }
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/RecurrenceRule",
        "@id":"/api/recurrence_rules/1",
        "@type":"RecurrenceRule",
        "store":"/api/stores/1",
        "orgName":"Acme",
        "name":null,
        "rule":"FREQ=WEEKLY",
        "template":{
          "@type":"Task",
          "address": {
            "streetAddress": @string@
          },
          "after":"11:30",
          "before":"12:00"
        },
        "arbitraryPriceTemplate": null,
        "pricingRuleSet": null,
        "manualSupplements": [],
        "isCancelled":false,
        "paused":false,
        "startDate":"2024-01-15T00:00:00+01:00",
        "endDate":"2024-06-30T00:00:00+02:00"
      }
      """

  Scenario: Create recurrence rule with an end date before the start date
    Given the fixtures files are loaded:
      | users.yml           |
      | stores.yml          |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules" with body:
      """
      {
        "store":"/api/stores/1",
        "rule":"FREQ=WEEKLY;",
        "startDate":"2024-06-30",
        "endDate":"2024-01-15",
        "template": {
          "@type":"Task",
          "address": {
            "streetAddress": "1, Rue de Rivoli, 75004 Paris"
          },
          "after":"11:30",
          "before":"12:00"
        }
      }
      """
    Then the response status code should be 400
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/ConstraintViolationList",
        "@type":"ConstraintViolationList",
        "hydra:title":@string@,
        "hydra:description":"endDate: The end date must be after the start date",
        "violations":[
          {
            "propertyPath":"endDate",
            "message":"The end date must be after the start date",
            "code":null
          }
        ]
      }
      """

  Scenario: Update recurrence rule (single task, new address)
    Given the fixtures files are loaded:
      | users.yml            |
      | addresses.yml        |
      | recurrence_rules.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/recurrence_rules/1" with body:
      """
      {
        "template": {
          "@type":"Task",
          "address": {
            "streetAddress": "52, Rue de Rivoli, 75004 Paris"
          },
          "after":"11:30",
          "before":"12:30"
        }
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/RecurrenceRule",
        "@id":"/api/recurrence_rules/1",
        "@type":"RecurrenceRule",
        "store":"/api/stores/1",
        "orgName":"Acme",
        "name":null,
        "rule":"FREQ=WEEKLY",
        "template":{
          "@type":"Task",
          "address": {
            "streetAddress": @string@
          },
          "after":"11:30",
          "before":"12:30"
        },
        "arbitraryPriceTemplate": null,
        "pricingRuleSet": null,
        "manualSupplements": [],
        "isCancelled":false,
        "paused":false,
        "startDate":null,
        "endDate":null
      }
      """

  Scenario: Update recurrence rule address telephone (multiple tasks)
    Given the fixtures files are loaded:
      | users.yml            |
      | addresses.yml        |
      | recurrence_rules.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/recurrence_rules/2" with body:
      """
      {
        "template": {
          "@type":"hydra:Collection",
          "hydra:member":[
            {
              "address":{
                "streetAddress":"272, rue Saint Honor\u00e9 75001 Paris 1er",
                "telephone":"+33612345678",
                "description":"Lorem ipsum",
                "contactName":"John Doe"
              },
              "after":"11:30",
              "before":"12:00"
            },
            {
              "address":{
                "streetAddress":"18, avenue Ledru-Rollin 75012 Paris 12\u00e8me"
              },
              "after":"12:30",
              "before":"13:00"
            }
          ]
        }
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/RecurrenceRule",
        "@id":"/api/recurrence_rules/2",
        "@type":"RecurrenceRule",
        "rule":"FREQ=WEEKLY;BYDAY=MO,FR",
        "template":{
          "@type":"hydra:Collection",
          "hydra:member":[
            {
              "address":{
                "streetAddress":"272, rue Saint Honor\u00e9 75001 Paris 1er",
                "telephone":"+33612345678",
                "description":"Lorem ipsum",
                "contactName":"John Doe"
              },
              "after":"11:30",
              "before":"12:00"
            },
            {
              "address":{
                "streetAddress":"18, avenue Ledru-Rollin 75012 Paris 12ème"
              },
              "after":"12:30",
              "before":"13:00"
            }
          ]
        },
        "store":"/api/stores/1",
        "orgName":"Acme",
        "name":null,
        "arbitraryPriceTemplate": null,
        "pricingRuleSet": null,
        "manualSupplements": [],
        "isCancelled":false,
        "paused":false,
        "startDate":null,
        "endDate":null
      }
      """

  Scenario: List recurrence rules
    Given the fixtures files are loaded:
      | users.yml            |
      | addresses.yml        |
      | recurrence_rules.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/recurrence_rules"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/RecurrenceRule",
        "@id":"/api/recurrence_rules",
        "@type":"hydra:Collection",
        "hydra:member": @array@,
        "hydra:totalItems":3
      }
      """

  Scenario: Get soft deleted recurrence rules
    Given the fixtures files are loaded:
      | users.yml            |
      | addresses.yml        |
      | recurrence_rules.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/recurrence_rules/3"
    Then the response status code should be 404

  Scenario: Delete recurrence rules
    Given the fixtures files are loaded:
      | users.yml            |
      | addresses.yml        |
      | recurrence_rules.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "DELETE" request to "/api/recurrence_rules/2"
    Then the response status code should be 204

  Scenario: Apply recurrence rule
    Given the fixtures files are loaded:
      | users.yml            |
      | addresses.yml        |
      | recurrence_rules.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/2/between" with body:
      """
      {
        "after": "2021-02-12T00:00:00+01:00",
        "before": "2021-02-12T23:59:59+01:00"
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/RecurrenceRule",
        "@id":"/api/recurrence_rules/2",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@id":"/api/tasks/1",
            "@type":"Task",
            "packages": [],
            "weight": null,
            "barcode": @array@
          },
          {
            "@id":"/api/tasks/2",
            "@type":"Task",
            "packages": [],
            "weight": null,
            "barcode": @array@
          }
        ],
        "hydra:totalItems":2
      }
      """

  Scenario: Apply recurrence rule creates delivery
    Given the fixtures files are loaded:
      | sylius_products.yml  |
      | sylius_taxation.yml  |
      | payment_methods.yml  |
      | users.yml            |
      | addresses.yml        |
      | recurrence_rules.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/4/between" with body:
      """
      {
        "after": "2021-02-12T00:00:00+01:00",
        "before": "2021-02-12T23:59:59+01:00"
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/RecurrenceRule",
        "@id":"/api/recurrence_rules/4",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@id":"/api/tasks/1",
            "@type":"Task",
            "packages": [],
            "weight": null,
            "barcode": @array@
            },
          {
            "@id":"/api/tasks/2",
            "@type":"Task",
            "packages": [],
            "weight": null,
            "barcode": @array@
            },
          {
            "@id":"/api/tasks/3",
            "@type":"Task",
            "packages": [],
            "weight": null,
            "barcode": @array@
            }
        ],
        "hydra:totalItems":3
      }
      """

  Scenario: Generate orders based on the recurrence rules with an implicit timeSlot
    Given the current time is "2025-04-14 9:00:00"
    Given the fixtures files are loaded:
      | sylius_products.yml  |
      | sylius_taxation.yml  |
      | payment_methods.yml  |
      | users.yml            |
      | recurrence_rules_w_time_slot_pricing.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2025-04-14"
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/RecurrenceRuleGeneration",
        "@id": "/api/recurrence_rule_generations/1",
        "@type": "RecurrenceRuleGeneration",
        "date": "2025-04-14",
        "status": "completed",
        "succeeded": 1,
        "failed": 0,
        "attempts": 1,
        "errors": []
      }
      """
    Then the database should contain an order with a total price 699

  Scenario: Generate orders based on the recurrence rules with a range not belonging to a timeSlot
    Given the current time is "2025-04-21 11:00:00"
    Given the fixtures files are loaded:
      | sylius_products.yml  |
      | sylius_taxation.yml  |
      | payment_methods.yml  |
      | users.yml            |
      | recurrence_rules_w_distance_pricing.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2025-04-21"
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/RecurrenceRuleGeneration",
        "@id": "/api/recurrence_rule_generations/1",
        "@type": "RecurrenceRuleGeneration",
        "date": "2025-04-21",
        "status": "completed",
        "succeeded": 1,
        "failed": 0,
        "attempts": 1,
        "errors": []
      }
      """
    Then the database should contain an order with a total price 500

  Scenario: Can not generate orders based on the recurrence rules in the past
    Given the fixtures files are loaded:
      | sylius_products.yml  |
      | sylius_taxation.yml  |
      | payment_methods.yml  |
      | users.yml            |
      | recurrence_rules_w_distance_pricing.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2025-04-21"
    Then the response status code should be 400
    And the response should be in JSON
    And the JSON should match:
      """
      {
      "@context": "/api/contexts/Error",
      "@type": "hydra:Error",
      "hydra:title": "An error occurred",
      "hydra:description": "Date must be in the future",
      "trace":@array@
      }
      """

  Scenario: Generate orders by-weekly based on the recurrence rules
    Given the current time is "2025-04-21 11:00:00"
    Given the fixtures files are loaded:
      | sylius_products.yml  |
      | sylius_taxation.yml  |
      | payment_methods.yml  |
      | users.yml            |
      | recurrence_rules_byweekly.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2025-04-21"
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/RecurrenceRuleGeneration",
        "@id": "/api/recurrence_rule_generations/1",
        "@type": "RecurrenceRuleGeneration",
        "date": "2025-04-21",
        "status": "completed",
        "succeeded": 1,
        "failed": 0,
        "attempts": 1,
        "errors": []
      }
      """
    Then the database should contain 1 order
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2025-04-28"
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/RecurrenceRuleGeneration",
        "@id": "/api/recurrence_rule_generations/2",
        "@type": "RecurrenceRuleGeneration",
        "date": "2025-04-28",
        "status": "completed",
        "succeeded": 0,
        "failed": 0,
        "attempts": 1,
        "errors": []
      }
      """
    Then the database should contain 1 order
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2025-05-05"
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/RecurrenceRuleGeneration",
        "@id": "/api/recurrence_rule_generations/3",
        "@type": "RecurrenceRuleGeneration",
        "date": "2025-05-05",
        "status": "completed",
        "succeeded": 1,
        "failed": 0,
        "attempts": 1,
        "errors": []
      }
      """
    Then the database should contain 2 orders

  Scenario: Dont generate orders based on the disabled recurrence rule
    Given the current time is "2025-04-14 9:00:00"
    Given the fixtures files are loaded:
      | sylius_products.yml  |
      | sylius_taxation.yml  |
      | payment_methods.yml  |
      | users.yml            |
      | recurrence_rules_disabled.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2025-04-15"
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/RecurrenceRuleGeneration",
        "@id": "/api/recurrence_rule_generations/1",
        "@type": "RecurrenceRuleGeneration",
        "date": "2025-04-15",
        "status": "completed",
        "succeeded": 0,
        "failed": 0,
        "attempts": 1,
        "errors": []
      }
      """
    Then the database should contain 0 orders

  Scenario: Dont generate tasks based on a recurrence rule that can not make a delivery
    Given the current time is "2025-04-14 9:00:00"
    Given the fixtures files are loaded:
      | sylius_products.yml  |
      | sylius_taxation.yml  |
      | payment_methods.yml  |
      | users.yml            |
      | recurrence_rules_legacy.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    # The dashboard asks for the date on every load, so the tasks would pile up
    When I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2025-04-14"
    Then the response status code should be 201
    When I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2025-04-14"
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/RecurrenceRuleGeneration",
        "@id": "/api/recurrence_rule_generations/1",
        "@type": "RecurrenceRuleGeneration",
        "date": "2025-04-14",
        "status": "completed",
        "succeeded": 0,
        "failed": 0,
        "attempts": 1,
        "errors": []
      }
      """
    Then the database should contain 0 orders
    And the database should contain 0 tasks


  Scenario: Watch a generation that already ran for the date
    Given the current time is "2025-04-14 9:00:00"
    Given the fixtures files are loaded:
      | sylius_products.yml  |
      | sylius_taxation.yml  |
      | payment_methods.yml  |
      | users.yml            |
      | recurrence_rules_w_time_slot_pricing.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2025-04-14"
    Then the response status code should be 201
    # Asking a second time does not run the date again: it is done for the day
    # until a rule changes, and the run that did it is handed back. No
    # "Content-Type" either: the dashboard posts no body, so it sends none.
    When I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2025-04-14"
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/RecurrenceRuleGeneration",
        "@id": "/api/recurrence_rule_generations/1",
        "@type": "RecurrenceRuleGeneration",
        "date": "2025-04-14",
        "status": "completed",
        "succeeded": 1,
        "failed": 0,
        "attempts": 1,
        "errors": []
      }
      """
    Then the database should contain 1 order
    # The dashboard follows the run by its own URI while it is in progress
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/recurrence_rule_generations/1"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/RecurrenceRuleGeneration",
        "@id": "/api/recurrence_rule_generations/1",
        "@type": "RecurrenceRuleGeneration",
        "date": "2025-04-14",
        "status": "completed",
        "succeeded": 1,
        "failed": 0,
        "attempts": 1,
        "errors": []
      }
      """

  Scenario: Generate orders with a GET request
    Given the current time is "2025-04-14 9:00:00"
    Given the fixtures files are loaded:
      | sylius_products.yml  |
      | sylius_taxation.yml  |
      | payment_methods.yml  |
      | users.yml            |
      | recurrence_rules_w_time_slot_pricing.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    # The endpoint answered a GET before the generation moved to a worker, and
    # clients out there still call it that way
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/recurrence_rules/generate_orders?date=2025-04-14"
    Then the response status code should be 201
    And the response should be in JSON
    # On a GET, API Platform names the run after the endpoint that made it
    # rather than after the run itself - which is the "@id" this endpoint has
    # always returned. The POST above is the one that hands back a usable URI.
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/RecurrenceRuleGeneration",
        "@id": "/api/recurrence_rules/generate_orders",
        "@type": "RecurrenceRuleGeneration",
        "date": "2025-04-14",
        "status": "completed",
        "succeeded": 1,
        "failed": 0,
        "attempts": 1,
        "errors": []
      }
      """
    Then the database should contain 1 order

  Scenario: Update the pricing rule set of a recurrence rule
    Given the fixtures files are loaded:
      | users.yml            |
      | addresses.yml        |
      | recurrence_rules.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/recurrence_rules/1" with body:
      """
      {
        "pricingRuleSet": "/api/pricing_rule_sets/6"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@id":"/api/recurrence_rules/1",
        "pricingRuleSet": "/api/pricing_rule_sets/6",
        "@*@": "@*@"
      }
      """

  Scenario: Can not delete a pricing rule set chosen for a recurrence rule
    Given the fixtures files are loaded:
      | users.yml            |
      | addresses.yml        |
      | recurrence_rules.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/recurrence_rules/1" with body:
      """
      {
        "pricingRuleSet": "/api/pricing_rule_sets/6"
      }
      """
    Then the response status code should be 200
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "DELETE" request to "/api/pricing_rule_sets/6"
    Then the response status code should be 400
    And the JSON node "hydra:description" should contain "AppBundle\Entity\Task\RecurrenceRule#1"

  Scenario: Generate orders keeps the manual supplements of the recurrence rule
    Given the fixtures files are loaded:
      | sylius_products.yml               |
      | sylius_taxation.yml               |
      | payment_methods.yml               |
      | users.yml                         |
      | store_with_manual_supplements.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/deliveries" with body:
      """
      {
        "store": "/api/stores/1",
        "pickup": {
          "address": "24, Rue de la Paix",
          "doneBefore": "tomorrow 13:00"
        },
        "dropoff": {
          "address": "48, Rue de Rivoli",
          "doneBefore": "tomorrow 13:30"
        },
        "rrule": "FREQ=WEEKLY;BYDAY=MO",
        "order": {
          "manualSupplements": [
            {
              "pricingRule": "/api/pricing_rules/3",
              "quantity": 1
            }
          ]
        }
      }
      """
    Then the response status code should be 201
    And the JSON node "order.total" should be equal to "699"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/recurrence_rules/1"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@id": "/api/recurrence_rules/1",
        "manualSupplements": [
          {
            "pricingRule": "/api/pricing_rules/3",
            "quantity": 1,
            "@*@": "@*@"
          }
        ],
        "@*@": "@*@"
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/recurrence_rules/generate_orders?date=2030-01-07"
    Then the response status code should be 201
    And the JSON node "succeeded" should be equal to "1"
    When I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/orders/2"
    Then the response status code should be 200
    # Base: 499, supplement: 200
    And the JSON node "total" should be equal to "699"

  Scenario: Update the manual supplements of a recurrence rule
    Given the fixtures files are loaded:
      | sylius_products.yml               |
      | sylius_taxation.yml               |
      | payment_methods.yml               |
      | users.yml                         |
      | store_with_manual_supplements.yml |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/deliveries" with body:
      """
      {
        "store": "/api/stores/1",
        "pickup": {
          "address": "24, Rue de la Paix",
          "doneBefore": "tomorrow 13:00"
        },
        "dropoff": {
          "address": "48, Rue de Rivoli",
          "doneBefore": "tomorrow 13:30"
        },
        "rrule": "FREQ=WEEKLY;BYDAY=MO",
        "order": {
          "manualSupplements": [
            {
              "pricingRule": "/api/pricing_rules/3",
              "quantity": 1
            }
          ]
        }
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/recurrence_rules/1" with body:
      """
      {
        "template": {
          "@type": "hydra:Collection",
          "hydra:member": [
            {
              "type": "PICKUP",
              "address": {
                "streetAddress": "24, Rue de la Paix"
              },
              "after": "12:45",
              "before": "13:00"
            },
            {
              "type": "DROPOFF",
              "address": {
                "streetAddress": "48, Rue de Rivoli"
              },
              "after": "13:15",
              "before": "13:30"
            }
          ]
        },
        "manualSupplements": [
          {
            "pricingRule": "/api/pricing_rules/4",
            "quantity": 2
          }
        ]
      }
      """
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@id":"/api/recurrence_rules/1",
        "manualSupplements": [
          {
            "pricingRule": "/api/pricing_rules/4",
            "quantity": 2,
            "@*@": "@*@"
          }
        ],
        "@*@": "@*@"
      }
      """
    # Not a manual supplement
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/recurrence_rules/1" with body:
      """
      {
        "template": {
          "@type": "hydra:Collection",
          "hydra:member": [
            {
              "type": "PICKUP",
              "address": {
                "streetAddress": "24, Rue de la Paix"
              },
              "after": "12:45",
              "before": "13:00"
            },
            {
              "type": "DROPOFF",
              "address": {
                "streetAddress": "48, Rue de Rivoli"
              },
              "after": "13:15",
              "before": "13:30"
            }
          ]
        },
        "manualSupplements": [
          {
            "pricingRule": "/api/pricing_rules/1",
            "quantity": 1
          }
        ]
      }
      """
    Then the response status code should be 400
    # The invalid update is not saved
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/recurrence_rules/1"
    Then the JSON node "manualSupplements" should have 1 element
    And the JSON node "manualSupplements[0].pricingRule" should be equal to "/api/pricing_rules/4"

  Scenario: Update only the name of a recurrence rule created from a delivery
    Given the fixtures files are loaded:
      | sylius_products.yml |
      | sylius_taxation.yml |
      | payment_methods.yml |
      | users.yml           |
      | stores.yml          |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/deliveries" with body:
      """
      {
        "store": "/api/stores/1",
        "pickup": {
          "address": "24, Rue de la Paix",
          "doneBefore": "tomorrow 13:00"
        },
        "dropoff": {
          "address": "48, Rue de Rivoli",
          "doneBefore": "tomorrow 13:30"
        },
        "rrule": "FREQ=WEEKLY;BYDAY=MO"
      }
      """
    Then the response status code should be 201
    # The template keeps the seconds of the times of the delivery
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/recurrence_rules/1" with body:
      """
      {
        "name": "Weekly"
      }
      """
    Then the response status code should be 200
    And the JSON node "name" should be equal to "Weekly"
    And the JSON node "template.hydra:member[0].before" should be equal to "13:00:00"
