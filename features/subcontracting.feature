Feature: Subcontracting

  Background:
    Given the fixtures files are loaded:
      | sylius_taxation.yml |
      | sylius_products.yml |
      | payment_methods.yml |
      | stores.yml          |
    And the setting "default_tax_category" has value "tva_livraison"
    And the setting "subject_to_vat" has value "1"
    And the current time is "2026-12-07 09:00:00"
    And the store with name "Acme" has an OAuth client named "Coop A" with scope "subcontracting"
    And the OAuth client with name "Coop A" has an access token
    And the store with name "Acme" is a contractor of "https://a.coopcycle.org"

  Scenario: A request waits for a dispatcher when no acceptance rule matches
    When I add "Content-Type" header equal to "application/json"
    And I add "Accept" header equal to "application/json"
    And the OAuth client "Coop A" sends a "POST" request to "/api/subcontracting/requests" with body:
      """
      {
        "remoteId": "0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01",
        "chain": ["a.coopcycle.org"],
        "price": 1000,
        "currency": "EUR",
        "expiresAt": "2026-12-07T09:30:00+01:00",
        "tasks": [
          {
            "ref": "a.coopcycle.org/tasks/1",
            "type": "PICKUP",
            "address": {
              "streetAddress": "24, Rue de la Paix Paris",
              "postalCode": "75002",
              "geo": { "latitude": 48.870473, "longitude": 2.331933 }
            },
            "before": "2026-12-07T11:00:00+01:00"
          },
          {
            "ref": "a.coopcycle.org/tasks/2",
            "type": "DROPOFF",
            "address": {
              "streetAddress": "48, Rue de Rivoli Paris",
              "postalCode": "75004",
              "geo": { "latitude": 48.857127, "longitude": 2.354766 },
              "contactName": "John Doe",
              "telephone": "+33612345678"
            },
            "after": "2026-12-07T11:00:00+01:00",
            "before": "2026-12-07T12:00:00+01:00",
            "packages": [{ "name": "SMALL", "quantity": 2 }],
            "weight": 3000
          }
        ]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "id": @integer@,
        "remoteId": "0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01",
        "state": "pending",
        "rejectionReason": null,
        "tasks": []
      }
      """
    When I add "Accept" header equal to "application/json"
    And the OAuth client "Coop A" sends a "GET" request to "/api/subcontracting/requests/1"
    Then the response status code should be 200
    And the JSON node "state" should be equal to "pending"
    When I add "Accept" header equal to "application/json"
    And the OAuth client "Coop A" sends a "POST" request to "/api/subcontracting/requests/1/withdraw"
    Then the response status code should be 200
    And the JSON node "state" should be equal to "withdrawn"

  Scenario: The same request sent twice is only received once
    Given the contractor of the store "Acme" accepts the postal codes "75" automatically
    When I add "Content-Type" header equal to "application/json"
    And I add "Accept" header equal to "application/json"
    And the OAuth client "Coop A" sends a "POST" request to "/api/subcontracting/requests" with body:
      """
      {
        "remoteId": "0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01",
        "chain": ["a.coopcycle.org"],
        "price": 1000,
        "currency": "EUR",
        "expiresAt": "2026-12-07T09:30:00+01:00",
        "tasks": [
          {
            "ref": "a.coopcycle.org/tasks/1",
            "type": "PICKUP",
            "address": {
              "streetAddress": "24, Rue de la Paix Paris",
              "postalCode": "75002",
              "geo": { "latitude": 48.870473, "longitude": 2.331933 }
            },
            "before": "2026-12-07T11:00:00+01:00"
          },
          {
            "ref": "a.coopcycle.org/tasks/2",
            "type": "DROPOFF",
            "address": {
              "streetAddress": "48, Rue de Rivoli Paris",
              "postalCode": "75004",
              "geo": { "latitude": 48.857127, "longitude": 2.354766 }
            },
            "before": "2026-12-07T12:00:00+01:00"
          }
        ]
      }
      """
    Then the response status code should be 201
    And the JSON should match:
      """
      {
        "id": 1,
        "remoteId": "0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01",
        "state": "accepted",
        "rejectionReason": null,
        "tasks": [
          { "ref": "a.coopcycle.org/tasks/1", "status": "TODO" },
          { "ref": "a.coopcycle.org/tasks/2", "status": "TODO" }
        ]
      }
      """
    And the subcontract request "0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01" has a delivery with an order total of 1200
    When I add "Content-Type" header equal to "application/json"
    And I add "Accept" header equal to "application/json"
    And the OAuth client "Coop A" sends a "POST" request to "/api/subcontracting/requests" with body:
      """
      {
        "remoteId": "0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01",
        "chain": ["a.coopcycle.org"],
        "price": 1000,
        "currency": "EUR",
        "expiresAt": "2026-12-07T09:30:00+01:00",
        "tasks": [
          {
            "ref": "a.coopcycle.org/tasks/1",
            "type": "PICKUP",
            "address": {
              "streetAddress": "24, Rue de la Paix Paris",
              "postalCode": "75002",
              "geo": { "latitude": 48.870473, "longitude": 2.331933 }
            },
            "before": "2026-12-07T11:00:00+01:00"
          },
          {
            "ref": "a.coopcycle.org/tasks/2",
            "type": "DROPOFF",
            "address": {
              "streetAddress": "48, Rue de Rivoli Paris",
              "postalCode": "75004",
              "geo": { "latitude": 48.857127, "longitude": 2.354766 }
            },
            "before": "2026-12-07T12:00:00+01:00"
          }
        ]
      }
      """
    Then the response status code should be 201
    And the JSON node "id" should be equal to 1
    And the JSON node "state" should be equal to "accepted"
    When I add "Accept" header equal to "application/json"
    And the OAuth client "Coop A" sends a "POST" request to "/api/subcontracting/requests/1/withdraw"
    Then the response status code should be 409

  Scenario Outline: A request we can't take is rejected right away
    Given the contractor of the store "Acme" accepts the postal codes "75" automatically
    And the contractor of the store "Acme" is closed on ISO weekday 2
    When I add "Content-Type" header equal to "application/json"
    And I add "Accept" header equal to "application/json"
    And the OAuth client "Coop A" sends a "POST" request to "/api/subcontracting/requests" with body:
      """
      {
        "remoteId": "0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01",
        "chain": <chain>,
        "currency": "<currency>",
        "expiresAt": "<expiresAt>",
        "tasks": [
          {
            "ref": "a.coopcycle.org/tasks/1",
            "type": "PICKUP",
            "address": {
              "streetAddress": "24, Rue de la Paix Paris",
              "postalCode": "75002",
              "geo": { "latitude": 48.870473, "longitude": 2.331933 }
            },
            "before": "<before>"
          },
          {
            "ref": "a.coopcycle.org/tasks/2",
            "type": "DROPOFF",
            "address": {
              "streetAddress": "48, Rue de Rivoli Paris",
              "postalCode": "75004",
              "geo": { "latitude": 48.857127, "longitude": 2.354766 }
            },
            "before": "<before>"
          }
        ]
      }
      """
    Then the response status code should be 201
    And the JSON node "state" should be equal to "rejected"
    And the JSON node "rejectionReason" should be equal to "<reason>"

    Examples:
      | chain                          | currency | expiresAt                 | before                    | reason            |
      | ["a.coopcycle.org", "nginx"]   | EUR      | 2026-12-07T09:30:00+01:00 | 2026-12-07T12:00:00+01:00 | loop              |
      | ["a.coopcycle.org"]            | GBP      | 2026-12-07T09:30:00+01:00 | 2026-12-07T12:00:00+01:00 | currency_mismatch |
      | ["a.coopcycle.org"]            | EUR      | 2026-12-07T08:30:00+01:00 | 2026-12-07T12:00:00+01:00 | expired           |
      | ["a.coopcycle.org"]            | EUR      | 2026-12-08T09:30:00+01:00 | 2026-12-08T12:00:00+01:00 | closed            |

  Scenario: A request must start with a pickup and end with a dropoff
    When I add "Content-Type" header equal to "application/json"
    And I add "Accept" header equal to "application/json"
    And the OAuth client "Coop A" sends a "POST" request to "/api/subcontracting/requests" with body:
      """
      {
        "remoteId": "0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01",
        "chain": ["a.coopcycle.org"],
        "currency": "EUR",
        "expiresAt": "2026-12-07T09:30:00+01:00",
        "tasks": [
          {
            "ref": "a.coopcycle.org/tasks/2",
            "type": "DROPOFF",
            "address": {
              "streetAddress": "48, Rue de Rivoli Paris",
              "geo": { "latitude": 48.857127, "longitude": 2.354766 }
            },
            "before": "2026-12-07T12:00:00+01:00"
          },
          {
            "ref": "a.coopcycle.org/tasks/1",
            "type": "PICKUP",
            "address": {
              "streetAddress": "24, Rue de la Paix Paris",
              "geo": { "latitude": 48.870473, "longitude": 2.331933 }
            },
            "before": "2026-12-07T11:00:00+01:00"
          }
        ]
      }
      """
    Then the response status code should be 400
    And the JSON node "violations[0].message" should be equal to "The first task must be a pickup, and the last one a dropoff."

  Scenario: Only a contractor's API app can send requests
    Given the store with name "Acme2" has an OAuth client named "Other" with scope "subcontracting"
    And the OAuth client with name "Other" has an access token
    When I add "Content-Type" header equal to "application/json"
    And I add "Accept" header equal to "application/json"
    And the OAuth client "Other" sends a "POST" request to "/api/subcontracting/requests" with body:
      """
      {
        "remoteId": "0b5c6bd0-7d5c-4c39-9d2b-6b3c1a0a8f01",
        "chain": ["a.coopcycle.org"],
        "currency": "EUR",
        "expiresAt": "2026-12-07T09:30:00+01:00",
        "tasks": [
          {
            "ref": "a.coopcycle.org/tasks/1",
            "type": "PICKUP",
            "address": {
              "streetAddress": "24, Rue de la Paix Paris",
              "geo": { "latitude": 48.870473, "longitude": 2.331933 }
            },
            "before": "2026-12-07T11:00:00+01:00"
          },
          {
            "ref": "a.coopcycle.org/tasks/2",
            "type": "DROPOFF",
            "address": {
              "streetAddress": "48, Rue de Rivoli Paris",
              "geo": { "latitude": 48.857127, "longitude": 2.354766 }
            },
            "before": "2026-12-07T12:00:00+01:00"
          }
        ]
      }
      """
    Then the response status code should be 403
