Feature: Orders

  Scenario: Not authorized to list orders
    Given the fixtures files are loaded:
      | products.yml        |
      | restaurants.yml     |
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/orders"
    Then the response status code should be 403

  Scenario: Not authorized to retrieve order
    Given the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
    And the user "sarah" is loaded:
      | email      | sarah@coopcycle.org |
      | password   | 123456            |
    And the user "bob" has ordered something at the restaurant with id "1"
    Given the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/orders/1"
    Then the response status code should be 403

  Scenario: User can retrieve own orders
    Given the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
    And the user "bob" has ordered something at the restaurant with id "1"
    Given the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/orders/1"
    Then the response status code should be 200

  Scenario: Restaurant owner can retrieve order
    Given the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
    And the user "sarah" is loaded:
      | email      | sarah@coopcycle.org |
      | password   | 123456            |
    Given the user "bob" has ordered something at the restaurant with id "1"
    And the user "sarah" has role "ROLE_RESTAURANT"
    And the restaurant with id "1" belongs to user "sarah"
    Given the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/orders/1"
    Then the response status code should be 200

  Scenario: Create order (legacy options payload)
    Given the current time is "2017-09-02 11:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
      | telephone  | 0033612345678     |
      | givenName  | Bob               |
      | familyName | Doe               |
    And the user "bob" has delivery address:
      | streetAddress | 1, rue de Rivoli    |
      | postalCode    | 75004               |
      | geo           | 48.855799, 2.359207 |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/orders" with body:
      """
      {
        "restaurant": "/api/restaurants/1",
        "shippingAddress": "/api/addresses/4",
        "shippedAt": "2017-09-02 12:30:00",
        "items": [{
          "product": "PIZZA",
          "quantity": 1,
          "options": [
            "PIZZA_TOPPING_PEPPERONI"
          ]
        }, {
          "product": "HAMBURGER",
          "quantity": 2
        }]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
    """
    {
      "@context":"/api/contexts/Order",
      "@id":"@string@.startsWith('/api/orders')",
      "@type":"http://schema.org/Order",
      "customer":{"@*@":"@*@"},
      "restaurant":{
        "@id":"/api/restaurants/1",
        "@type":"http://schema.org/Restaurant",
        "name":"Nodaiwa",
        "image":@string@,
        "bannerImage":@string@,
        "address":{
          "@id":"@string@.startsWith('/api/addresses')",
          "@type":"http://schema.org/Place",
          "geo":{
            "@type":"GeoCoordinates",
            "latitude":@double@,
            "longitude":@double@
          },
          "provider": null,
          "streetAddress":"272, rue Saint Honoré 75001 Paris 1er",
          "name":null,
          "telephone": null,
          "description": null,
          "contactName": null
        },
        "telephone":"+33612345678",
        "loopeatEnabled":false,
        "loopeatMandatory":false,
        "isOpen":false,
        "nextOpeningDate":"@string@.isDateTime()",
        "tags":@array@,
        "badges":@array@
      },
      "shippingAddress":{
        "@id":"@string@.startsWith('/api/addresses')",
        "@type":"http://schema.org/Place",
        "geo":{
          "@type":"GeoCoordinates",
          "latitude":48.855799,
          "longitude":2.359207
        },
        "provider": null,
        "streetAddress":"1, rue de Rivoli",
        "name":null,
        "telephone": null,
        "description": null,
        "contactName": null
      },
      "items":[
        {
          "@id":"@string@.startsWith('/api/orders/1/items')",
          "@type":"OrderItem",
          "id":@integer@,
          "quantity":@integer@,
          "unitPrice":@integer@,
          "total":@integer@,
          "name":@string@,
          "variantName": "@string@",
          "adjustments":{"@*@":"@*@"},
          "vendor":{
            "@id":"/api/restaurants/1",
            "name":"Nodaiwa"
          },
          "player":{
            "@id":"/api/customers/1",
            "@type":"Customer",
            "email":"bob@coopcycle.org",
            "phoneNumber":"+33612345678",
            "telephone":"+33612345678",
            "username":"bob",
            "fullName":"Bob Doe",
            "tags":@array@
          }
        },
        {
          "@id":"@string@.startsWith('/api/orders/1/items')",
          "@type":"OrderItem",
          "id":@integer@,
          "quantity":@integer@,
          "unitPrice":@integer@,
          "total":@integer@,
          "name":@string@,
          "variantName": "@string@",
          "adjustments":{"@*@":"@*@"},
          "vendor":{
            "@id":"/api/restaurants/1",
            "name":"Nodaiwa"
          },
          "player":{
            "@id":"/api/customers/1",
            "@type":"Customer",
            "email":"bob@coopcycle.org",
            "phoneNumber":"+33612345678",
            "telephone":"+33612345678",
            "username":"bob",
            "fullName":"Bob Doe",
            "tags":@array@
          }
        }
      ],
      "adjustments":{"@*@":"@*@"},
      "id":@integer@,
      "number":null,
      "total":@integer@,
      "itemsTotal":@integer@,
      "taxTotal":@integer@,
      "state":"cart",
      "notes": null,
      "createdAt":@string@,
      "shippedAt":"@string@.startsWith('2017-09-02T12:30:00')",
      "preparationExpectedAt":null,
      "pickupExpectedAt":null,
      "reusablePackagingEnabled": false,
      "reusablePackagingQuantity": @integer@,
      "vendor":{"@*@":"@*@"},
      "shippingTimeRange":["2017-09-02T12:25:00+02:00","2017-09-02T12:35:00+02:00"],
      "takeaway":false,
      "preparationTime":null,
      "shippingTime":null,
      "hasReceipt":false,
      "paymentMethod":"CARD",
      "assignedTo":null,
      "invitation":null,
      "events":@array@,
      "paymentGateway":@string@,
      "hasEdenredCredentials":@boolean@
    }
    """

  Scenario: Create order
    Given the current time is "2017-09-02 11:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
      | telephone  | 0033612345678     |
      | givenName  | Bob               |
      | familyName | Doe               |
    And the user "bob" has delivery address:
      | streetAddress | 1, rue de Rivoli    |
      | postalCode    | 75004               |
      | geo           | 48.855799, 2.359207 |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/orders" with body:
      """
      {
        "restaurant": "/api/restaurants/1",
        "shippingAddress": "/api/addresses/4",
        "shippedAt": "2017-09-02 12:30:00",
        "items": [{
          "product": "PIZZA",
          "quantity": 1,
          "options": [
            {"code": "PIZZA_TOPPING_PEPPERONI", "quantity": 1}
          ]
        }, {
          "product": "HAMBURGER",
          "quantity": 2
        }]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
    """
    {
      "@context":"/api/contexts/Order",
      "@id":"@string@.startsWith('/api/orders')",
      "@type":"http://schema.org/Order",
      "customer":{"@*@":"@*@"},
      "restaurant":{
        "@id":"/api/restaurants/1",
        "@type":"http://schema.org/Restaurant",
        "name":"Nodaiwa",
        "image":@string@,
        "bannerImage":@string@,
        "address":{
          "@id":"@string@.startsWith('/api/addresses')",
          "@type":"http://schema.org/Place",
          "geo":{
            "@type":"GeoCoordinates",
            "latitude":@double@,
            "longitude":@double@
          },
          "provider": null,
          "streetAddress":"272, rue Saint Honoré 75001 Paris 1er",
          "name":null,
          "telephone": null,
          "description": null,
          "contactName": null
        },
        "telephone":"+33612345678",
        "loopeatEnabled":false,
        "loopeatMandatory":false,
        "isOpen":false,
        "nextOpeningDate":"@string@.isDateTime()",
        "tags":@array@,
        "badges":@array@
      },
      "shippingAddress":{
        "@id":"@string@.startsWith('/api/addresses')",
        "@type":"http://schema.org/Place",
        "geo":{
          "@type":"GeoCoordinates",
          "latitude":48.855799,
          "longitude":2.359207
        },
        "provider": null,
        "streetAddress":"1, rue de Rivoli",
        "name":null,
        "telephone": null,
        "description": null,
        "contactName": null
      },
      "items":[
        {
          "@id":"@string@.startsWith('/api/orders/1/items')",
          "@type":"OrderItem",
          "id":@integer@,
          "quantity":@integer@,
          "unitPrice":@integer@,
          "total":@integer@,
          "name":@string@,
          "variantName": "@string@",
          "adjustments":{"@*@":"@*@"},
          "vendor":{
            "@id":"/api/restaurants/1",
            "name":"Nodaiwa"
          },
          "player":{
            "@id":"/api/customers/1",
            "@type":"Customer",
            "email":"bob@coopcycle.org",
            "phoneNumber":"+33612345678",
            "telephone":"+33612345678",
            "username":"bob",
            "fullName":"Bob Doe",
            "tags":@array@
          }
        },
        {
          "@id":"@string@.startsWith('/api/orders/1/items')",
          "@type":"OrderItem",
          "id":@integer@,
          "quantity":@integer@,
          "unitPrice":@integer@,
          "total":@integer@,
          "name":@string@,
          "variantName": "@string@",
          "adjustments":{"@*@":"@*@"},
          "vendor":{
            "@id":"/api/restaurants/1",
            "name":"Nodaiwa"
          },
          "player":{
            "@id":"/api/customers/1",
            "@type":"Customer",
            "email":"bob@coopcycle.org",
            "phoneNumber":"+33612345678",
            "telephone":"+33612345678",
            "username":"bob",
            "fullName":"Bob Doe",
            "tags":@array@
          }
        }
      ],
      "adjustments":{"@*@":"@*@"},
      "id":@integer@,
      "number":null,
      "total":@integer@,
      "itemsTotal":@integer@,
      "taxTotal":@integer@,
      "state":"cart",
      "notes": null,
      "createdAt":@string@,
      "shippedAt":"@string@.startsWith('2017-09-02T12:30:00')",
      "preparationExpectedAt":null,
      "pickupExpectedAt":null,
      "reusablePackagingEnabled": false,
      "reusablePackagingQuantity": @integer@,
      "vendor":{"@*@":"@*@"},
      "shippingTimeRange":["2017-09-02T12:25:00+02:00","2017-09-02T12:35:00+02:00"],
      "takeaway":false,
      "preparationTime":null,
      "shippingTime":null,
      "hasReceipt":false,
      "paymentMethod":"CARD",
      "assignedTo":null,
      "invitation":null,
      "events":@array@,
      "paymentGateway":@string@,
      "hasEdenredCredentials":@boolean@
    }
    """

  Scenario: Calculate order timing
    Given the current time is "2017-09-02 11:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And I send a "POST" request to "/api/orders/timing" with body:
      """
      {
        "restaurant": "/api/restaurants/1",
        "shippingAddress": {
          "streetAddress": "190 Rue de Rivoli, Paris",
          "postalCode": "75001",
          "addressLocality": "Paris",
          "geo": {
            "latitude": 48.863814,
            "longitude": 2.3329
          }
        },
        "items": [{
          "product": "PIZZA",
          "quantity": 1,
          "options": [
            "PIZZA_TOPPING_PEPPERONI"
          ]
        }, {
          "product": "HAMBURGER",
          "quantity": 2
        }]
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "preparation":"15 minutes",
        "shipping":"1 minute 35 seconds",
        "asap":"2017-09-02T11:55:00+02:00",
        "range":[
          "2017-09-02T11:50:00+02:00",
          "2017-09-02T12:00:00+02:00"
        ],
        "today":true,
        "fast":false,
        "diff":"50 - 60",
        "choices":@array@,
        "ranges":@array@,
        "behavior":@string@
      }
      """

  Scenario: Get order timing
    Given the current time is "2017-09-02 11:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
    And the user "bob" is authenticated
    And the user "bob" has ordered something at the restaurant with id "1"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/orders/1/timing"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "preparation":"@string@.matchRegex('/^[0-9]+ minutes$/')",
        "shipping":"10 minutes",
        "asap":"@string@.isDateTime()",
        "range": @array@,
        "today":@boolean@,
        "fast":@boolean@,
        "diff":"@string@.matchRegex('/^[0-9]+ - [0-9]+$/')",
        "choices":@array@,
        "ranges":@array@,
        "behavior":@string@
      }
      """

  Scenario: Get order timing with holidays
    Given the current time is "2017-09-02 11:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the restaurant with id "1" is closed between "2017-09-02 09:00:00" and "2017-09-04 11:00:00"
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
    And the user "bob" is authenticated
    And the user "bob" has ordered something at the restaurant with id "1"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/orders/1/timing"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "preparation":"@string@.matchRegex('/^[0-9]+ minutes$/')",
        "shipping":"10 minutes",
        "asap":"@string@.startsWith('2017-09-04T11:55:00')",
        "range": @array@,
        "today":@boolean@,
        "fast":@boolean@,
        "diff":"@string@.matchRegex('/^[0-9]+ - [0-9]+$/')",
        "choices":@array@,
        "ranges":@array@,
        "behavior":@string@
      }
      """

  Scenario: Create order with address
    Given the current time is "2017-09-02 11:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
      | telephone  | 0033612345678     |
      | givenName  | Bob               |
      | familyName | Doe               |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/orders" with body:
      """
      {
        "restaurant": "/api/restaurants/1",
        "shippingAddress": {
          "streetAddress": "190 Rue de Rivoli, Paris",
          "postalCode": "75001",
          "addressLocality": "Paris",
          "geo": {
            "latitude": 48.863814,
            "longitude": 2.3329
          },
          "contactName": null
        },
        "shippedAt": "2017-09-02 12:30:00",
        "items": [{
          "product": "PIZZA",
          "quantity": 1,
          "options": [
            "PIZZA_TOPPING_PEPPERONI"
          ]
        }, {
          "product": "HAMBURGER",
          "quantity": 2
        }]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
    """
    {
      "@context":"/api/contexts/Order",
      "@id":"@string@.startsWith('/api/orders')",
      "@type":"http://schema.org/Order",
      "customer":{"@*@":"@*@"},
      "restaurant":{
        "@id":"/api/restaurants/1",
        "@type":"http://schema.org/Restaurant",
        "name":"Nodaiwa",
        "image":@string@,
        "bannerImage":@string@,
        "address":{
          "@id":"@string@.startsWith('/api/addresses')",
          "@type":"http://schema.org/Place",
          "geo":{
            "@type":"GeoCoordinates",
            "latitude":@double@,
            "longitude":@double@
          },
          "provider": null,
          "streetAddress":"272, rue Saint Honoré 75001 Paris 1er",
          "name":null,
          "telephone": null,
          "description": null,
          "contactName": null
        },
        "telephone":"+33612345678",
        "isOpen":false,
        "nextOpeningDate":"@string@.isDateTime()",
        "loopeatEnabled":false,
        "loopeatMandatory":false,
        "tags":@array@,
        "badges":@array@
      },
      "shippingAddress":{
        "@id":"@string@.startsWith('/api/addresses')",
        "@type":"http://schema.org/Place",
        "geo":{
          "@type":"GeoCoordinates",
          "latitude": 48.863814,
          "longitude": 2.3329
        },
        "provider": null,
        "streetAddress":"190 Rue de Rivoli, Paris",
        "name":null,
        "telephone": null,
        "description": null,
        "contactName": null
      },
      "items":[
        {
          "@id":@string@,
          "@type":"OrderItem",
          "id":@integer@,
          "quantity":@integer@,
          "unitPrice":@integer@,
          "total":@integer@,
          "name":@string@,
          "variantName": "@string@",
          "adjustments":{"@*@":"@*@"},
          "vendor":{"@*@":"@*@"},
          "player":{"@*@":"@*@"}
        },
        {
          "@id":@string@,
          "@type":"OrderItem",
          "id":@integer@,
          "quantity":@integer@,
          "unitPrice":@integer@,
          "total":@integer@,
          "name":@string@,
          "variantName": "@string@",
          "adjustments":{"@*@":"@*@"},
          "vendor":{"@*@":"@*@"},
          "player":{"@*@":"@*@"}
        }
      ],
      "adjustments":{"@*@":"@*@"},
      "id":@integer@,
      "number":null,
      "total":@integer@,
      "itemsTotal":@integer@,
      "taxTotal":@integer@,
      "state":"cart",
      "notes": null,
      "createdAt":@string@,
      "shippedAt":"@string@.startsWith('2017-09-02T12:30:00')",
      "preparationExpectedAt":null,
      "pickupExpectedAt":null,
      "reusablePackagingEnabled": false,
      "reusablePackagingQuantity": @integer@,
      "vendor":{"@*@":"@*@"},
      "shippingTimeRange":@array@,
      "takeaway":false,
      "preparationTime":null,
      "shippingTime":null,
      "hasReceipt":false,
      "paymentMethod":"CARD",
      "assignedTo":null,
      "invitation":null,
      "events":@array@,
      "paymentGateway":@string@,
      "hasEdenredCredentials":@boolean@
    }
    """

  Scenario: Create order without shipping date
    Given the current time is "2017-09-02 13:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
      | telephone  | 0033612345678     |
      | givenName  | Bob               |
      | familyName | Doe               |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/orders" with body:
      """
      {
        "restaurant": "/api/restaurants/1",
        "shippingAddress": {
          "streetAddress": "190 Rue de Rivoli, Paris",
          "postalCode": "75001",
          "addressLocality": "Paris",
          "geo": {
            "latitude": 48.863814,
            "longitude": 2.3329
          },
          "contactName": null
        },
        "items": [{
          "product": "PIZZA",
          "quantity": 1,
          "options": [
            "PIZZA_TOPPING_PEPPERONI"
          ]
        }, {
          "product": "HAMBURGER",
          "quantity": 2
        }]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Order",
        "@id":"@string@.startsWith('/api/orders')",
        "@type":"http://schema.org/Order",
        "customer":{
          "@id":"@string@.startsWith('/api/customers')",
          "@type":"Customer",
          "username":"bob",
          "email":"bob@coopcycle.org",
          "telephone": "+33612345678",
          "phoneNumber": "+33612345678",
          "fullName": "Bob Doe",
          "tags":[]
        },
        "vendor":{"@*@":"@*@"},
        "restaurant":{
          "@id":"/api/restaurants/1",
          "@type":"http://schema.org/Restaurant",
          "name":"Nodaiwa",
          "image":@string@,
          "bannerImage":@string@,
          "address":{
            "@id":"@string@.startsWith('/api/addresses')",
            "@type":"http://schema.org/Place",
            "geo":{
              "@type":"GeoCoordinates",
              "latitude":@double@,
              "longitude":@double@
            },
            "provider": null,
            "streetAddress":"272, rue Saint Honoré 75001 Paris 1er",
            "name":null,
            "telephone": null,
            "description": null,
            "contactName": null
          },
          "telephone":"+33612345678",
          "isOpen":true,
          "nextOpeningDate":"@string@.isDateTime()",
          "loopeatEnabled":false,
          "loopeatMandatory":false,
          "tags":@array@,
          "badges":@array@
        },
        "shippingAddress":{
          "@id":"@string@.startsWith('/api/addresses')",
          "@type":"http://schema.org/Place",
          "geo":{
            "@type":"GeoCoordinates",
            "latitude": 48.863814,
            "longitude": 2.3329
          },
          "provider": null,
          "streetAddress":"190 Rue de Rivoli, Paris",
          "name":null,
          "telephone": null,
          "description": null,
          "contactName": null
        },
        "items":[
          {
            "@id":@string@,
            "@type":"OrderItem",
            "id":@integer@,
            "quantity":@integer@,
            "unitPrice":@integer@,
            "total":@integer@,
            "name":@string@,
            "variantName": "@string@",
            "adjustments":{"@*@":"@*@"},
            "vendor":{"@*@":"@*@"},
            "player":{"@*@":"@*@"}
          },
          {
            "@id":@string@,
            "@type":"OrderItem",
            "id":@integer@,
            "quantity":@integer@,
            "unitPrice":@integer@,
            "total":@integer@,
            "name":@string@,
            "variantName": "@string@",
            "adjustments":{"@*@":"@*@"},
            "vendor":{"@*@":"@*@"},
            "player":{"@*@":"@*@"}
          }
        ],
        "adjustments":{"@*@":"@*@"},
        "id":@integer@,
        "number":null,
        "total":@integer@,
        "itemsTotal":@integer@,
        "taxTotal":@integer@,
        "state":"cart",
        "notes": null,
        "createdAt":@string@,
        "shippedAt":"@string@.isDateTime()",
        "shippingTimeRange":["2017-09-02T13:20:00+02:00","2017-09-02T13:30:00+02:00"],
        "preparationExpectedAt":null,
        "pickupExpectedAt":null,
        "reusablePackagingEnabled": false,
        "reusablePackagingQuantity": @integer@,
        "takeaway":false,
        "assignedTo":"@string@||@null@",
        "preparationTime":"@string@||@null@",
        "shippingTime":"@string@||@null@",
        "paymentMethod":"@string@||@null@",
        "hasReceipt":@boolean@,
        "invitation":null,
        "events":@array@,
        "paymentGateway":@string@,
        "hasEdenredCredentials":@boolean@
      }
      """

  Scenario: Create order with missing additional product option
    Given the current time is "2017-09-02 11:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the restaurant with id "1" has products:
      | code           |
      | PIZZA          |
      | FISH_AND_CHIPS |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
      | telephone  | 0033612345678     |
      | givenName  | Bob               |
      | familyName | Doe               |
    And the user "bob" has delivery address:
      | streetAddress | 1, rue de Rivoli    |
      | postalCode    | 75004               |
      | geo           | 48.855799, 2.359207 |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/orders" with body:
      """
      {
        "restaurant": "/api/restaurants/1",
        "shippingAddress": "/api/addresses/4",
        "shippedAt": "2017-09-02 12:30:00",
        "items": [{
          "product": "PIZZA",
          "quantity": 1,
          "options": [
            "PIZZA_TOPPING_PEPPERONI"
          ]
        }, {
          "product": "FISH_AND_CHIPS",
          "quantity": 2
        }]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
    """
    {
      "@context":"/api/contexts/Order",
      "@id":"@string@.startsWith('/api/orders')",
      "@type":"http://schema.org/Order",
      "customer":{"@*@":"@*@"},
      "restaurant":{"@*@":"@*@"},
      "shippingAddress":{
        "@id":"/api/addresses/4",
        "@type":"http://schema.org/Place",
        "geo":{
          "@type":"GeoCoordinates",
          "latitude":48.855799,
          "longitude":2.359207
        },
        "provider": null,
        "streetAddress":"1, rue de Rivoli",
        "telephone":null,
        "name":null,
        "description": null,
        "contactName": null
      },
      "items":[
        {
          "@id":@string@,
          "@type":"OrderItem",
          "id":@integer@,
          "quantity":1,
          "unitPrice":900,
          "total":900,
          "name":"Pizza",
          "variantName": "@string@",
          "vendor":{"@*@":"@*@"},
          "player":{"@*@":"@*@"},
          "adjustments":{
            "menu_item_modifier":[
              {
                "label":"1 × Pepperoni",
                "amount":0
              }
            ],
            "tax":[
              {
                "label":"TVA 10%",
                "amount":82
              }
            ]
          }
        },
        {
          "@id":@string@,
          "@type":"OrderItem",
          "id":@integer@,
          "quantity":2,
          "unitPrice":699,
          "total":1398,
          "name":"Fish and Chips",
          "variantName": "@string@",
          "vendor":{"@*@":"@*@"},
          "player":{"@*@":"@*@"},
          "adjustments":{
            "menu_item_modifier":[
              {
                "label":"1 × Gluten free",
                "amount":0
              }
            ],
            "tax":[
              {
                "label":"TVA 10%",
                "amount":127
              }
            ]
          }
        }
      ],
      "adjustments":{"@*@":"@*@"},
      "id":@integer@,
      "number":null,
      "total":@integer@,
      "itemsTotal":@integer@,
      "taxTotal":@integer@,
      "state":"cart",
      "notes": null,
      "createdAt":@string@,
      "shippedAt":"@string@.startsWith('2017-09-02T12:30:00')",
      "preparationExpectedAt":null,
      "pickupExpectedAt":null,
      "reusablePackagingEnabled": false,
      "reusablePackagingQuantity": @integer@,
      "vendor":{"@*@":"@*@"},
      "shippingTimeRange":["2017-09-02T12:25:00+02:00","2017-09-02T12:35:00+02:00"],
      "takeaway":false,
      "preparationTime":null,
      "shippingTime":null,
      "hasReceipt":false,
      "paymentMethod":"CARD",
      "assignedTo":null,
      "invitation":null,
      "events":@array@,
      "paymentGateway":@string@,
      "hasEdenredCredentials":@boolean@
    }
    """

  Scenario: Refuse order when restaurant is closed
    Given the current time is "2017-09-02 12:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has delivery address:
      | streetAddress | 1, rue de Rivoli    |
      | geo           | 48.855799, 2.359207 |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/orders" with body:
      """
      {
        "restaurant": "/api/restaurants/1",
        "shippingAddress": "/api/addresses/4",
        "shippedAt": "2017-09-03 12:00:00",
        "items": [{
          "product": "PIZZA",
          "quantity": 1,
          "options": [
            "PIZZA_TOPPING_PEPPERONI"
          ]
        }, {
          "product": "HAMBURGER",
          "quantity": 2
        }]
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
      "hydra:description":@string@,
      "violations":[
        {
          "propertyPath":"shippingTimeRange",
          "message":@string@,
          "code":@string@
        }
      ]
    }
    """

  Scenario: Delivery exceeds max distance
    Given the current time is "2017-09-02 11:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has delivery address:
      | streetAddress | Louis Blanc         |
      | geo           | 48.882305, 2.365448 |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/orders" with body:
      """
      {
        "restaurant": "/api/restaurants/1",
        "shippingAddress": "/api/addresses/4",
        "shippedAt": "2017-09-02 12:30:00",
        "items": [{
          "product": "PIZZA",
          "quantity": 1,
          "options": [
            "PIZZA_TOPPING_PEPPERONI"
          ]
        }, {
          "product": "HAMBURGER",
          "quantity": 2
        }]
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
      "hydra:description":@string@,
      "violations":[
        {
          "propertyPath":"shippingAddress",
          "message":@string@,
          "code":@string@
        }
      ]
    }
    """

  Scenario: Disabled product is ignored
    Given the current time is "2017-09-02 11:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
      | SALAD     |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
      | telephone  | 0033612345678     |
      | givenName  | Bob               |
      | familyName | Doe               |
    And the user "bob" has delivery address:
      | streetAddress | 1, rue de Rivoli    |
      | postalCode    | 75004               |
      | geo           | 48.855799, 2.359207 |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/orders" with body:
      """
      {
        "restaurant": "/api/restaurants/1",
        "shippingAddress": "/api/addresses/4",
        "shippedAt": "2017-09-02 12:30:00",
        "items": [{
          "product": "PIZZA",
          "quantity": 3,
          "options": [
            "PIZZA_TOPPING_PEPPERONI"
          ]
        }, {
          "product": "SALAD",
          "quantity": 1
        }]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Order",
        "@id":"/api/orders/1",
        "@type":"http://schema.org/Order",
        "customer":{"@*@":"@*@"},
        "restaurant":{"@*@":"@*@"},
        "shippingAddress":{"@*@":"@*@"},
        "shippedAt":"@string@.isDateTime()",
        "reusablePackagingEnabled":false,
        "reusablePackagingQuantity": @integer@,
        "id":@integer@,
        "number":null,
        "notes":null,
        "items":[
          {
            "@id":@string@,
            "@type":"OrderItem",
            "id":1,
            "quantity":3,
            "unitPrice":900,
            "total":2700,
            "name":"Pizza",
            "variantName": "@string@",
            "adjustments":{
              "menu_item_modifier":[
                {
                  "label":"1 × Pepperoni",
                  "amount":0
                }
              ],
              "tax":[
                {
                  "label":"TVA 10%",
                  "amount":245
                }
              ]
            },
            "vendor":{"@*@":"@*@"},
            "player":{"@*@":"@*@"}
          }
        ],
        "itemsTotal":@integer@,
        "total":@integer@,
        "state":"cart",
        "createdAt":"@string@.isDateTime()",
        "taxTotal":@integer@,
        "preparationExpectedAt":null,
        "pickupExpectedAt":null,
        "adjustments":@array@,
        "vendor":{"@*@":"@*@"},
        "shippingTimeRange":["2017-09-02T12:25:00+02:00","2017-09-02T12:35:00+02:00"],
        "takeaway":false,
        "preparationTime":null,
        "shippingTime":null,
        "hasReceipt":false,
        "paymentMethod":"CARD",
        "assignedTo":null,
        "invitation":null,
        "events":@array@,
        "paymentGateway":@string@,
        "hasEdenredCredentials":@boolean@
      }
      """

  Scenario: Shipping date is in the past
    Given the current time is "2017-09-03 12:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has delivery address:
      | streetAddress | 1, rue de Rivoli    |
      | geo           | 48.855799, 2.359207 |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/orders" with body:
      """
      {
        "restaurant": "/api/restaurants/1",
        "shippingAddress": "/api/addresses/4",
        "shippedAt": "2017-09-02 12:30:00",
        "items": [{
          "product": "PIZZA",
          "quantity": 1,
          "options": [
            "PIZZA_TOPPING_PEPPERONI"
          ]
        }, {
          "product": "HAMBURGER",
          "quantity": 2
        }]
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
      "hydra:description":@string@,
      "violations":[
        {
          "propertyPath":"shippingTimeRange",
          "message":@string@,
          "code":@string@
        }
      ]
    }
    """

  Scenario: Amount is not sufficient
    Given the current time is "2017-09-02 11:00:00"
    And the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the user "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" has delivery address:
      | streetAddress | 1, rue de Rivoli    |
      | geo           | 48.855799, 2.359207 |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/orders" with body:
      """
      {
        "restaurant": "/api/restaurants/1",
        "shippingAddress": "/api/addresses/4",
        "shippedAt": "2017-09-02 12:30:00",
        "items": [{
          "product": "HAMBURGER",
          "quantity": 1
        }]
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
      "hydra:description":@string@,
      "violations":[
        {
          "propertyPath":"total",
          "message":@string@,
          "code":null
        }
      ]
    }
    """

  Scenario: Validate cart
    Given the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
      | telephone  | 0033612345678     |
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    Given the user "bob" has created a cart at restaurant with id "1"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/orders/1/validate"
    Then the response status code should be 400
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/ConstraintViolationList",
        "@type":"ConstraintViolationList",
        "hydra:title":"An error occurred",
        "hydra:description":@string@,
        "violations":[
          {
            "propertyPath":"total",
            "message":@string@,
            "code":null
          }
        ]
      }
      """

  Scenario: Get cart payment details
    Given the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
      | telephone  | 0033612345678     |
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    Given the user "bob" has created a cart at restaurant with id "1"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/orders/1/payment"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":{
          "@*@":"@*@"
        },
        "@type":"PaymentDetailsOutput",
        "@id":@string@,
        "stripeAccount":null,
        "payments":@array@
      }
      """

  Scenario: Get cart payment methods for guest
    Given the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the setting "stripe_test_publishable_key" has value "pk_1234567890"
    And the setting "stripe_test_secret_key" has value "sk_1234567890"
    And the setting "stripe_test_connect_client_id" has value "ca_1234567890"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And I send a "POST" request to "/api/carts/session" with body:
      """
      {
        "restaurant": "/api/restaurants/1"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/CartSession",
        "@id": @string@,
        "@type": "CartSession",
        "token":@string@,
        "cart":{
          "@id":"/api/orders/1",
          "@type":"http://schema.org/Order",
          "customer":null,
          "restaurant":"/api/restaurants/1",
          "shippingAddress":null,
          "shippedAt":null,
          "shippingTimeRange": null,
          "reusablePackagingEnabled":false,
          "reusablePackagingQuantity": @integer@,
          "notes":null,
          "items":[],
          "itemsTotal":0,
          "total":0,
          "adjustments":{"@*@":"@*@"},
          "fulfillmentMethod":"delivery",
          "invitation":null,
          "paymentGateway":@string@,
          "hasEdenredCredentials":@boolean@
        }
      }
      """
    Given the client is authenticated with last response token
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And I send an authenticated "GET" request to "/api/orders/1/payment_methods"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":{"@*@":"@*@"},
        "@type":"PaymentMethodsOutput",
        "@id":@string@,
        "methods":[
          {
            "type":"card"
          }
        ]
      }
      """

  Scenario: Get cart payment details for guest
    Given the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And I send a "POST" request to "/api/carts/session" with body:
      """
      {
        "restaurant": "/api/restaurants/1"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/CartSession",
        "@id": @string@,
        "@type": "CartSession",
        "token":@string@,
        "cart":{
          "@id":"/api/orders/1",
          "@type":"http://schema.org/Order",
          "customer":null,
          "restaurant":"/api/restaurants/1",
          "shippingAddress":null,
          "shippedAt":null,
          "shippingTimeRange": null,
          "reusablePackagingEnabled":false,
          "reusablePackagingQuantity": @integer@,
          "notes":null,
          "items":[],
          "itemsTotal":0,
          "total":0,
          "adjustments":{"@*@":"@*@"},
          "fulfillmentMethod":"delivery",
          "invitation":null,
          "paymentGateway":@string@,
          "hasEdenredCredentials":@boolean@
        }
      }
      """
    Given a guest has added a payment to order at restaurant with id "1"
    Given the client is authenticated with last response token
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And I send an authenticated "GET" request to "/api/orders/1/payment"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":{
          "@*@":"@*@"
        },
        "@type":"PaymentDetailsOutput",
        "@id":@string@,
        "stripeAccount":null,
        "payments":@array@
      }
      """

  Scenario: Get cart payment methods
    Given the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
      | telephone  | 0033612345678     |
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    And the setting "brand_name" has value "CoopCycle"
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the setting "stripe_test_publishable_key" has value "pk_1234567890"
    And the setting "stripe_test_secret_key" has value "sk_1234567890"
    And the setting "stripe_test_connect_client_id" has value "ca_1234567890"
    Given the user "bob" has created a cart at restaurant with id "1"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/orders/1/payment_methods"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":{"@*@":"@*@"},
        "@type":"PaymentMethodsOutput",
        "@id":@string@,
        "methods":[
          {
            "type":"card"
          }
        ]
      }
      """

  Scenario: Retrieve Centrifugo connection details for order
    Given the fixtures files are loaded:
      | payment_methods.yml |
      | products.yml        |
      | restaurants.yml     |
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the restaurant with id "1" has products:
      | code      |
      | PIZZA     |
      | HAMBURGER |
    Given the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
    And the user "bob" is authenticated
    And the user "bob" has ordered something at the restaurant with id "1"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/orders/1/centrifugo"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Centrifugo",
        "@id":"/api/centrifugo/token",
        "@type":"Centrifugo",
        "token":@string@,
        "namespace":@string@,
        "channel":"coopcycle_order_events#1"
      }
      """

  Scenario: Retrieve all orders via OAuth, then retrieve one order
    Given the fixtures files are loaded with purge:
      | setup_default.yml |
    And the PHP memory limit is set to "1024M"
    Given the fixtures files are loaded:
      | package_delivery_orders.yml ||
    And there is an OAuth client named "Acme" with scopes "orders:all"
    And the OAuth client with name "Acme" has an access token with scope "orders:all"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "GET" request to "/api/orders"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Order",
        "@id":"/api/orders",
        "@type":"hydra:Collection",
        "hydra:totalItems":100,
        "hydra:member":[
          {
            "@id": @string@,
            "@type": "http://schema.org/Order",
            "shippingAddress": @string@,
            "shippingTimeRange": [
              "@string@.isDateTime()",
              "@string@.isDateTime()"
            ],
            "number": @string@,
            "total": @integer@,
            "state": "fulfilled",
            "createdAt": "@string@.isDateTime()",
            "client": "@string@.startsWith('/api/stores/')",
            "paymentGateway": @string@,
            "assignedTo": "@string@||@null@",
            "subcontract": null
          },
          "@array_previous_repeat@"
        ],
        "hydra:view":{
          "@id":"/api/orders?page=1",
          "@type":"hydra:PartialCollectionView",
          "hydra:first":"/api/orders?page=1",
          "hydra:last":"/api/orders?page=4",
          "hydra:next":"/api/orders?page=2"
        },
        "hydra:search":{
          "@*@":"@*@"
        }
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "GET" request to "/api/orders/1"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Order",
        "@id":"/api/orders/1",
        "@type":"http://schema.org/Order",
        "customer":null,
        "shippingAddress":{
          "@*@":"@*@"
        },
        "events":@array@,
        "reusablePackagingEnabled":@boolean@,
        "shippingTimeRange":@array@,
        "takeaway":@boolean@,
        "id":1,
        "number":@string@,
        "notes":null,
        "items":@array@,
        "itemsTotal":@integer@,
        "total":@integer@,
        "state":"fulfilled",
        "createdAt":"@string@.isDateTime()",
        "taxTotal":@integer@,
        "restaurant":null,
        "vendor":null,
        "shippedAt":"@string@.isDateTime()",
        "preparationExpectedAt":null,
        "pickupExpectedAt":null,
        "preparationTime":null,
        "shippingTime":null,
        "reusablePackagingQuantity":0,
        "hasReceipt":false,
        "paymentMethod":"CARD",
        "assignedTo":null,
        "subcontract":null,
        "adjustments":{
          "@*@":"@*@"
        },
        "hasEdenredCredentials":false,
        "invitation":null,
        "paymentGateway":"stripe"
      }
      """
