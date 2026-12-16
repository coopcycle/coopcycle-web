Feature: Tasks
  Scenario: Retrieve tasks check order task.doneBefore ASC and pickup before dropoff (GH #4277)
      Given the fixtures files are loaded:
        | tasks.yml           |
      And the courier "bob" is loaded:
        | email     | bob@coopcycle.org |
        | password  | 123456            |
        | telephone | 0033612345678     |
      And the user "bob" has role "ROLE_DISPATCHER"
      And the user "bob" is authenticated
      And the tasks with comments matching "#bob" are assigned to "bob"
      When I add "Content-Type" header equal to "application/ld+json"
      And I add "Accept" header equal to "application/ld+json"
      And the user "bob" sends a "GET" request to "/api/tasks?date=2018-04-03"
      Then the response status code should be 200
      And the response should be in JSON
      And the JSON should match:
      """
      {
        "@context": "/api/contexts/Task",
        "@id": "/api/tasks",
        "@type": "hydra:Collection",
        "hydra:totalItems":4,
        "hydra:member":[
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"PICKUP",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"@string@.isDateTime().startsWith('2018-04-03T08:00:00')",
            "before":"@string@.isDateTime().startsWith('2018-04-03T10:30:00')",
            "doneAfter":"@string@.isDateTime().startsWith('2018-04-03T08:00:00')",
            "doneBefore":"@string@.isDateTime().startsWith('2018-04-03T10:30:00')",
            "comments":"#bob",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"bob",
            "subcontract":null,
            "previous":null,
            "group":null,
            "tags":@array@,
            "doorstep":@boolean@,
            "ref":null,
            "recurrenceRule":null,
            "metadata":@array@,
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "orgName":"",
            "images":[],
            "next":null,
            "packages": [],
            "barcode":{"@*@":"@*@"},
            "createdAt":"@string@.isDateTime()",
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@"
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"@string@.isDateTime().startsWith('2018-04-03T08:00:00')",
            "before":"@string@.isDateTime().startsWith('2018-04-03T10:30:00')",
            "doneAfter":"@string@.isDateTime().startsWith('2018-04-03T08:00:00')",
            "doneBefore":"@string@.isDateTime().startsWith('2018-04-03T10:30:00')",
            "comments":"#bob",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"bob",
            "subcontract":null,
            "previous":null,
            "group":null,
            "tags":@array@,
            "doorstep":@boolean@,
            "ref":null,
            "recurrenceRule":null,
            "metadata":@array@,
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "orgName":"",
            "images":[],
            "next":null,
            "packages":[],
            "barcode":{"@*@":"@*@"},
            "createdAt":"@string@.isDateTime()",
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@"
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"PICKUP",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"@string@.isDateTime().startsWith('2018-04-03T08:00:00')",
            "before":"@string@.isDateTime().startsWith('2018-04-03T12:30:00')",
            "doneAfter":"@string@.isDateTime().startsWith('2018-04-03T08:00:00')",
            "doneBefore":"@string@.isDateTime().startsWith('2018-04-03T12:30:00')",
            "comments":"#bob",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"bob",
            "subcontract":null,
            "previous":null,
            "group":null,
            "tags":@array@,
            "doorstep":@boolean@,
            "ref":null,
            "recurrenceRule":null,
            "metadata":@array@,
            "weight":null,
            "packages": [],
            "barcode":{"@*@":"@*@"},
            "hasIncidents": false,
            "incidents": [],
            "orgName":"",
            "images":[],
            "next":null,
            "createdAt":"@string@.isDateTime()",
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@"
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"@string@.isDateTime().startsWith('2018-04-03T08:00:00')",
            "before":"@string@.isDateTime().startsWith('2018-04-03T12:30:00')",
            "doneAfter":"@string@.isDateTime().startsWith('2018-04-03T08:00:00')",
            "doneBefore":"@string@.isDateTime().startsWith('2018-04-03T12:30:00')",
            "comments":"#bob",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"bob",
            "subcontract":null,
            "previous":null,
            "group":null,
            "tags":@array@,
            "doorstep":@boolean@,
            "ref":null,
            "recurrenceRule":null,
            "metadata":@array@,
            "weight":null,
            "packages": [],
            "barcode":{"@*@":"@*@"},
            "hasIncidents": false,
            "incidents": [],
            "orgName":"",
            "images":[],
            "next":null,
            "createdAt":"@string@.isDateTime()",
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@"
          }
        ],
        "hydra:view": {
            "@id": "/api/tasks?date=2018-04-03",
            "@type": "hydra:PartialCollectionView"
        },
        "hydra:search": {
            "@type": "hydra:IriTemplate",
            "hydra:template": "/api/tasks{?date,assigned,organization}",
            "hydra:variableRepresentation": "BasicRepresentation",
            "hydra:mapping": [
                {
                    "@type": "IriTemplateMapping",
                    "variable": "date",
                    "property": "date",
                    "required": false
                },
                {
                    "@type": "IriTemplateMapping",
                    "variable": "assigned",
                    "property": "assigned",
                    "required": false
                },
                {
                    "@type": "IriTemplateMapping",
                    "variable": "organization",
                    "property": "organization",
                    "required": false
                }
            ]
          }
      }
      """

  Scenario: Retrieve assigned tasks
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/me/tasks/2018-03-02"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskList",
        "@id":"@string@.startsWith('/api/task_lists/')",
        "id": "@integer@",
        "@type":"TaskList",
        "items":[
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@context": "/api/contexts/Task",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"@string@.isDateTime().startsWith('2018-03-02T11:30:00')",
            "before":"@string@.isDateTime().startsWith('2018-03-02T12:00:00')",
            "doneAfter":"@string@.isDateTime().startsWith('2018-03-02T11:30:00')",
            "doneBefore":"@string@.isDateTime().startsWith('2018-03-02T12:00:00')",
            "comments":"#bob",
            "updatedAt":"@string@.isDateTime()",
            "previous":null,
            "tags":@array@,
            "doorstep":@boolean@,
            "metadata": {
              "has_loopeat_returns": false
            },
            "weight":null,
            "hasIncidents": false,
            "orgName":"",
            "next":null,
            "packages":[],
            "createdAt":"@string@.isDateTime()"
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@context": "/api/contexts/Task",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"DONE",
            "address":{"@*@":"@*@"},
            "after":"@string@.isDateTime().startsWith('2018-03-02T12:00:00')",
            "before":"@string@.isDateTime().startsWith('2018-03-02T12:30:00')",
            "doneAfter":"@string@.isDateTime().startsWith('2018-03-02T12:00:00')",
            "doneBefore":"@string@.isDateTime().startsWith('2018-03-02T12:30:00')",
            "comments":"#bob",
            "updatedAt":"@string@.isDateTime()",
            "previous":null,
            "tags":@array@,
            "doorstep":@boolean@,
            "metadata": {
              "has_loopeat_returns": false
            },
            "weight":null,
            "hasIncidents": false,
            "orgName":"",
            "next":null,
            "packages":[],
            "createdAt":"@string@.isDateTime()"
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@context": "/api/contexts/Task",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"@string@.isDateTime().startsWith('2018-03-02T12:00:00')",
            "before":"@string@.isDateTime().startsWith('2018-03-02T12:30:00')",
            "doneAfter":"@string@.isDateTime().startsWith('2018-03-02T12:00:00')",
            "doneBefore":"@string@.isDateTime().startsWith('2018-03-02T12:30:00')",
            "comments":"#bob",
            "updatedAt":"@string@.isDateTime()",
            "previous":null,
            "tags":@array@,
            "doorstep":@boolean@,
            "metadata": {
              "has_loopeat_returns": false
            },
            "weight":null,
            "hasIncidents": false,
            "orgName":"",
            "next":null,
            "packages":[],
            "createdAt":"@string@.isDateTime()"
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@context": "/api/contexts/Task",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"@string@.isDateTime().startsWith('2018-03-02T13:00:00')",
            "before":"@string@.isDateTime().startsWith('2018-03-02T13:30:00')",
            "doneAfter":"@string@.isDateTime().startsWith('2018-03-02T13:00:00')",
            "doneBefore":"@string@.isDateTime().startsWith('2018-03-02T13:30:00')",
            "comments":"#bob",
            "updatedAt":"@string@.isDateTime()",
            "previous":"@string@.startsWith('/api/tasks')",
            "tags":@array@,
            "doorstep":@boolean@,
            "metadata": {
              "has_loopeat_returns": false
            },
            "weight":null,
            "hasIncidents": false,
            "orgName":"",
            "next":null,
            "packages":[],
            "createdAt":"@string@.isDateTime()"
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@context": "/api/contexts/Task",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"DONE",
            "address":{"@*@":"@*@"},
            "after":"@string@.isDateTime().startsWith('2018-03-02T14:00:00')",
            "before":"@string@.isDateTime().startsWith('2018-03-02T14:30:00')",
            "doneAfter":"@string@.isDateTime().startsWith('2018-03-02T14:00:00')",
            "doneBefore":"@string@.isDateTime().startsWith('2018-03-02T14:30:00')",
            "comments":"#bob",
            "updatedAt":"@string@.isDateTime()",
            "previous":null,
            "tags":@array@,
            "doorstep":@boolean@,
            "metadata": {
              "has_loopeat_returns": false
            },
            "weight":null,
            "hasIncidents": false,
            "orgName":"",
            "next":null,
            "packages":[],
            "createdAt":"@string@.isDateTime()"
          }
        ],
        "distance":@integer@,
        "duration":@integer@,
        "polyline":@string@,
        "date":"2018-03-02",
        "username":"bob",
        "createdAt":"@string@.isDateTime()",
        "updatedAt":"@string@.isDateTime()"
      }
      """

  Scenario: Retrieve assigned tasks when not created yet
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/me/tasks/2020-03-02"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskList",
        "@id":"@string@.startsWith('/api/task_lists')",
        "id": "@integer@",
        "@type":"TaskList",
        "items":[],
        "distance":@integer@,
        "duration":@integer@,
        "polyline":@string@,
        "date":"2020-03-02",
        "username":"bob",
        "createdAt":"@string@.isDateTime()",
        "updatedAt":"@string@.isDateTime()"
      }
      """

  Scenario: Retrieve task events
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/tasks/2/events"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2/events",
        "@type":"hydra:Collection",
        "hydra:member":@array@,
        "hydra:totalItems":3,
        "hydra:search":{
          "@type":"hydra:IriTemplate",
          "hydra:template":"/api/tasks/2/events{?date,assigned,organization}",
          "hydra:variableRepresentation":"BasicRepresentation",
          "hydra:mapping":@array@
        }
      }
      """

  Scenario: Not authorized to retrieve task events
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the courier "sarah" is loaded:
      | email     | sarah@coopcycle.org |
      | password  | 123456              |
      | telephone | 0033612345678       |
    And the user "sarah" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/tasks/2/events"
    Then the response status code should be 403
    And the response should be in JSON

  Scenario: Mark task as done
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/2/done" with body:
      """
      {}
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2",
        "@type":"Task",
        "id":2,
        "type":"DROPOFF",
        "status":"DONE",
        "address":{"@*@":"@*@"},
        "after":"2018-03-02T11:30:00+01:00",
        "before":"2018-03-02T12:00:00+01:00",
        "doneAfter":"2018-03-02T11:30:00+01:00",
        "doneBefore":"2018-03-02T12:00:00+01:00",
        "comments":@string@,
        "createdAt":"@string@.isDateTime()",
        "updatedAt":"@string@.isDateTime()",
        "isAssigned":true,
        "assignedTo":"bob",
        "subcontract":null,
        "previous":null,
        "next":null,
        "group":{"@*@":"@*@"},
        "tags":@array@,
        "doorstep":false,
        "orgName":"",
        "images":[],
        "ref": null,
        "recurrenceRule":null,
        "metadata":{"zero_waste":false},
        "weight":null,
        "hasIncidents": false,
        "incidents": [],
        "packages": [],
        "emittedCo2": "@integer@",
        "traveledDistanceMeter": "@integer@",
        "barcode":{"@*@":"@*@"}
      }
      """

  Scenario: Reschedule failed or cancelled task
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/2/reschedule" with body:
      """
      {
	      "after": "2023-09-13T12:00:00+02:00",
	      "before": "2023-09-13T12:45:00+02:00"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2",
        "@type":"Task",
        "id":2,
        "type":"DROPOFF",
        "status":"TODO",
        "address":{"@*@":"@*@"},
        "after":"2023-09-13T12:00:00+02:00",
        "before":"2023-09-13T12:45:00+02:00",
        "doneAfter":"2023-09-13T12:00:00+02:00",
        "doneBefore":"2023-09-13T12:45:00+02:00",
        "comments":@string@,
        "createdAt":"@string@.isDateTime()",
        "updatedAt":"@string@.isDateTime()",
        "isAssigned":false,
        "assignedTo":null,
        "subcontract":null,
        "previous":null,
        "next":null,
        "group":{"@*@":"@*@"},
        "tags":@array@,
        "doorstep":false,
        "orgName":"",
        "images":[],
        "ref": null,
        "recurrenceRule":null,
        "metadata":{"zero_waste":false, "rescheduled":true},
        "weight":null,
        "hasIncidents": false,
        "incidents": [],
        "packages": [],
        "emittedCo2": "@integer@",
        "traveledDistanceMeter": "@integer@",
        "barcode":{"@*@":"@*@"}
      }
      """

  Scenario: Add task to a group
    Given the fixtures files are loaded:
      | tasks.yml           |
      | users.yml           |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    And I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/task_groups/1/tasks" with body:
      """
      {
        "tasks": [
          "/api/tasks/1",
          "/api/tasks/3"
        ]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
          "@context": "/api/contexts/TaskGroup",
          "@id": "/api/task_groups/1",
          "@type": "TaskGroup",
          "id": 1,
          "name": "Group #1",
          "tasks":"@array@.count(3)"
      }
      """

  Scenario: Remove task from a group
    Given the fixtures files are loaded:
      | tasks.yml           |
      | users.yml           |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "DELETE" request to "/api/tasks/2/group"
    Then the response status code should be 204
    When the user "bob" is authenticated
    And I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/task_groups/1"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/TaskGroup",
        "@id": "/api/task_groups/1",
        "@type": "TaskGroup",
        "id": 1,
        "name": "Group #1",
        "tasks": []
      }
      """

  Scenario: Delete a task group with its tasks
    Given the fixtures files are loaded:
      | tasks.yml           |
      | users.yml           |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "DELETE" request to "/api/task_groups/1?cancel_tasks=1"
    Then the response status code should be 204
    When the user "bob" is authenticated
    And I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/tasks/2"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON node "status" should be equal to "CANCELLED"
    And the JSON node "group" should be null

  Scenario: Delete a task group and keep its tasks
    Given the fixtures files are loaded:
      | tasks.yml           |
      | users.yml           |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "DELETE" request to "/api/task_groups/1"
    Then the response status code should be 204
    When the user "bob" is authenticated
    And I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/tasks/2"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON node "status" should be equal to "TODO"
    And the JSON node "group" should be null

  Scenario: Start a task
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/2/start" with body:
      """
      {}
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2",
        "@type":"Task",
        "id":2,
        "type":"DROPOFF",
        "status":"DOING",
        "address":{"@*@":"@*@"},
        "after":"2018-03-02T11:30:00+01:00",
        "before":"2018-03-02T12:00:00+01:00",
        "doneAfter":"2018-03-02T11:30:00+01:00",
        "doneBefore":"2018-03-02T12:00:00+01:00",
        "comments":@string@,
        "createdAt":"@string@.isDateTime()",
        "updatedAt":"@string@.isDateTime()",
        "isAssigned":true,
        "assignedTo":"bob",
        "subcontract":null,
        "previous":null,
        "next":null,
        "group":{"@*@":"@*@"},
        "tags":[],
        "doorstep":false,
        "orgName":"",
        "images":[],
        "ref": null,
        "recurrenceRule":null,
        "metadata":{"zero_waste":false},
        "weight":null,
        "hasIncidents": false,
        "incidents": [],
        "packages": [],
        "emittedCo2": "@integer@",
        "traveledDistanceMeter": "@integer@",
        "barcode":{"@*@":"@*@"}
      }
      """
    # Trying to start twice should do nothing
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/2/start" with body:
      """
      {}
      """
    Then the response status code should be 200

  Scenario: Mark task as done with contact name
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/2/done" with body:
      """
      {
        "contactName":"John Doe"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2",
        "@type":"Task",
        "id":2,
        "type":"DROPOFF",
        "status":"DONE",
        "address":{
          "@id":"/api/addresses/2",
          "@type":"http://schema.org/Place",
          "contactName":"John Doe",
          "description":null,
          "geo":{
            "@type":"GeoCoordinates",
            "latitude":48.846656,
            "longitude":2.369052
          },
          "provider": null,
          "streetAddress":"18, avenue Ledru-Rollin 75012 Paris 12ème",
          "telephone":null,
          "firstName":"John",
          "lastName":"Doe",
          "name":null
        },
        "comments":"#bob",
        "updatedAt":"@string@.isDateTime()",
        "group":"@*@",
        "images":[],
        "tags":[],
        "after":"2018-03-02T11:30:00+01:00",
        "before":"2018-03-02T12:00:00+01:00",
        "isAssigned":true,
        "doneAfter":"2018-03-02T11:30:00+01:00",
        "doneBefore":"2018-03-02T12:00:00+01:00",
        "assignedTo":"bob",
        "subcontract":null,
        "previous":null,
        "next":null,
        "doorstep":false,
        "orgName": "",
        "ref":null,
        "recurrenceRule": null,
        "metadata":@array@,
        "weight":null,
        "hasIncidents": false,
        "incidents": [],
        "packages": [],
        "barcode":@array@,
        "createdAt":"@string@.isDateTime()",
        "emittedCo2":@integer@,
        "traveledDistanceMeter":@integer@
      }
      """

  Scenario: Mark task as failed with notes
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/2/failed" with body:
      """
      {
        "notes": "Address not found"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2",
        "@type":"Task",
        "id":2,
        "type":"DROPOFF",
        "status":"FAILED",
        "address":{"@*@":"@*@"},
        "after":"2018-03-02T11:30:00+01:00",
        "before":"2018-03-02T12:00:00+01:00",
        "doneAfter":"2018-03-02T11:30:00+01:00",
        "doneBefore":"2018-03-02T12:00:00+01:00",
        "comments":@string@,
        "createdAt":"@string@.isDateTime()",
        "updatedAt":"@string@.isDateTime()",
        "isAssigned":true,
        "assignedTo":"bob",
        "subcontract":null,
        "previous":null,
        "next":null,
        "group":{"@*@":"@*@"},
        "tags":[],
        "doorstep":false,
        "orgName":"",
        "images":[],
        "ref": null,
        "recurrenceRule":null,
        "metadata":{"zero_waste":false},
        "weight":null,
        "hasIncidents": false,
        "incidents": [],
        "packages": [],
        "emittedCo2": "@integer@",
        "traveledDistanceMeter": "@integer@",
        "barcode":{"@*@":"@*@"}
      }
      """

  Scenario: Mark task as failed with failure reason via failed endpoint
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When the user "bob" sends a "GET" request to "/api/tasks/2"
    Then the response status code should be 200
    And the response should be in JSON
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/2/failed" with body:
      """
      {
        "reason": "DAMAGED"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2",
        "@type":"Task",
        "id":2,
        "type":"DROPOFF",
        "status":"FAILED",
        "address":{"@*@":"@*@"},
        "after":"2018-03-02T11:30:00+01:00",
        "before":"2018-03-02T12:00:00+01:00",
        "doneAfter":"2018-03-02T11:30:00+01:00",
        "doneBefore":"2018-03-02T12:00:00+01:00",
        "comments":@string@,
        "createdAt":"@string@.isDateTime()",
        "updatedAt":"@string@.isDateTime()",
        "isAssigned":true,
        "assignedTo":"bob",
        "subcontract":null,
        "previous":null,
        "next":null,
        "group":{"@*@":"@*@"},
        "tags":[],
        "doorstep":false,
        "orgName":"",
        "images":[],
        "ref": null,
        "recurrenceRule":null,
        "metadata":{"zero_waste":false},
        "weight":null,
        "hasIncidents": false,
        "incidents": [],
        "packages": [],
        "emittedCo2": "@integer@",
        "traveledDistanceMeter": "@integer@",
        "barcode":{"@*@":"@*@"}
      }
      """
    And the user "bob" sends a "GET" request to "/api/tasks/2/events"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2/events",
        "@type":"hydra:Collection",
        "hydra:member":[
          "@...@",
          {
            "@id":"@string@.startsWith('/api/task_events')",
            "@type":"TaskEvent",
            "name":"task:failed",
            "data":{"reason":"DAMAGED","notes":"DAMAGED"},
            "createdAt":"@string@.isDateTime()"
          },
          {
            "@id":"@string@.startsWith('/api/task_events')",
            "@type":"TaskEvent",
            "name":"task:incident-reported",
            "data":{"reason":"DAMAGED","notes":"DAMAGED"},
            "createdAt":"@string@.isDateTime()"
          }
        ],
        "hydra:totalItems":5,
        "hydra:search":{
          "@*@":"@*@"
        }
      }
      """

  Scenario: Task is already completed
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/7/done" with body:
      """
      {}
      """
    Then the response status code should be 400
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Error",
        "@type":"hydra:Error",
        "hydra:title":"An error occurred",
        "hydra:description":"Task #7 is already completed",
        "trace":@array@
      }
      """

  Scenario: Previous task must be completed before marking as done
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/5/done" with body:
      """
      {}
      """
    Then the response status code should be 400
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Error",
        "@type":"hydra:Error",
        "hydra:title":"An error occurred",
        "hydra:description":@string@,
        "trace":@array@
      }
      """

  Scenario: Previous task must be completed before marking as failed
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/5/failed" with body:
      """
      {}
      """
    Then the response status code should be 400
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Error",
        "@type":"hydra:Error",
        "hydra:title":"An error occurred",
        "hydra:description":@string@,
        "trace":@array@
      }
      """

  Scenario: Only assigned courier can mark a task as done
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the courier "steve" is loaded:
      | email     | steve@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "steve" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "steve" sends a "PUT" request to "/api/tasks/2/done" with body:
      """
      {}
      """
    Then the response status code should be 403
    And the response should be in JSON

  Scenario: Only assigned courier can mark a task as failed
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the courier "steve" is loaded:
      | email     | steve@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "steve" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "steve" sends a "PUT" request to "/api/tasks/2/failed" with body:
      """
      {}
      """
    Then the response status code should be 403
    And the response should be in JSON

  Scenario: Cancelled task can't be marked as done
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/6/done" with body:
      """
      {}
      """
    Then the response status code should be 400
    And the response should be in JSON

  Scenario: Cancelled task can't be marked as failed
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/6/failed" with body:
      """
      {}
      """
    Then the response status code should be 400
    And the response should be in JSON

  Scenario: Create task
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/tasks" with body:
      """
      {
        "type": "DROPOFF",
        "address": {
          "streetAddress": "101 Rue de la Paix, 75002 Paris",
          "postalCode": "75002",
          "addressLocality": "Paris",
          "description": "Sonner à l'interphone",
          "telephone": "+33612345678",
          "geo": {
            "latitude": 48.870473,
            "longitude": 2.331933
          }
        },
        "doneAfter": "2018-12-24T23:30:00+01:00",
        "doneBefore": "2018-12-24T23:59:59+01:00",
        "weight": 800
      }
      """
    Then the response status code should be 201
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"@string@.startsWith('/api/tasks')",
        "@type":"Task",
        "id":@integer@,
        "type":"DROPOFF",
        "status":"TODO",
        "address":{
          "@id":"@string@.startsWith('/api/addresses')",
          "@type":"http://schema.org/Place",
          "firstName":null,
          "lastName":null,
          "description": "Sonner à l'interphone",
          "geo":{
            "@type":"GeoCoordinates",
            "latitude":48.870473,
            "longitude":2.331933
          },
          "provider": null,
          "streetAddress":"101 Rue de la Paix, 75002 Paris",
          "telephone":"+33612345678",
          "name":null,
          "contactName": null
        },
        "after":"2018-12-24T23:30:00+01:00",
        "before":"2018-12-24T23:59:59+01:00",
        "doneAfter":"2018-12-24T23:30:00+01:00",
        "doneBefore":"2018-12-24T23:59:59+01:00",
        "comments":"",
        "updatedAt":"@string@.isDateTime()",
        "isAssigned":false,
        "assignedTo":null,
        "subcontract":null,
        "previous":null,
        "next":null,
        "group":null,
        "tags":@array@,
        "images":@array@,
        "doorstep":false,
        "orgName": "",
        "ref":null,
        "recurrenceRule": null,
        "metadata":@array@,
        "weight": 800,
        "hasIncidents": false,
        "incidents": [],
        "packages": [],
        "barcode":{"@*@":"@*@"},
        "createdAt":"@string@.isDateTime()",
        "emittedCo2": "@integer@",
        "traveledDistanceMeter": "@integer@"
      }
      """

  Scenario: Create task with after & before
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/tasks" with body:
      """
      {
        "type": "DROPOFF",
        "address": {
          "streetAddress": "101 Rue de la Paix, 75002 Paris",
          "postalCode": "75002",
          "addressLocality": "Paris",
          "description": "Sonner à l'interphone",
          "geo": {
            "latitude": 48.870473,
            "longitude": 2.331933
          }
        },
        "comments": "Hello, world",
        "after": "2018-12-24T23:30:00+01:00",
        "before": "2018-12-24T23:59:59+01:00",
        "tags": ["important"]
      }
      """
    Then the response status code should be 201
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"@string@.startsWith('/api/tasks')",
        "@type":"Task",
        "id":@integer@,
        "type":"DROPOFF",
        "status":"TODO",
        "address":{
          "@id":"@string@.startsWith('/api/addresses')",
          "@type":"http://schema.org/Place",
          "firstName":null,
          "lastName":null,
          "description": "Sonner à l'interphone",
          "geo":{
            "@type":"GeoCoordinates",
            "latitude":48.870473,
            "longitude":2.331933
          },
          "provider": null,
          "streetAddress":"101 Rue de la Paix, 75002 Paris",
          "telephone":null,
          "name":null,
          "contactName": null
        },
        "after":"2018-12-24T23:30:00+01:00",
        "before":"2018-12-24T23:59:59+01:00",
        "doneAfter":"2018-12-24T23:30:00+01:00",
        "doneBefore":"2018-12-24T23:59:59+01:00",
        "comments":"Hello, world",
        "updatedAt":"@string@.isDateTime()",
        "isAssigned":false,
        "assignedTo":null,
        "subcontract":null,
        "previous":null,
        "next":null,
        "group":null,
        "tags": [
          {"name":"Important","slug":"important","color":"#000000"}
        ],
        "images":@array@,
        "doorstep":false,
        "orgName": "",
        "ref":null,
        "recurrenceRule": null,
        "metadata":@array@,
        "weight":null,
        "hasIncidents": false,
        "incidents": [],
        "packages": [],
        "barcode":{"@*@":"@*@"},
        "createdAt":"@string@.isDateTime()",
        "emittedCo2": "@integer@",
        "traveledDistanceMeter": "@integer@"
      }
      """

  Scenario: Not authorized to create task
    Given the fixtures files are loaded:
      | dispatch.yml        |
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And I send a "POST" request to "/api/tasks" with body:
      """
      {
        "type": "DROPOFF",
        "address": {
          "streetAddress": "101 Rue de la Paix, 75002 Paris",
          "geo": {
            "latitude": 48.870473,
            "longitude": 2.331933
          }
          "provider": null,
        },
        "doneAfter": "2018-12-24T23:30:00+01:00",
        "doneBefore": "2018-12-24T23:59:59+01:00"
      }
      """
    Then the response status code should be 401

  Scenario: Not authorized to retrieve task
    Given the fixtures files are loaded:
      | deliveries.yml      |
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
    And the user "bob" has role "ROLE_STORE"
    And the store with name "Acme2" belongs to user "bob"
    Given the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    When the user "bob" sends a "GET" request to "/api/tasks/1"
    Then the response status code should be 403
    And the response should be in JSON

  Scenario: Authorized to retrieve task
    Given the fixtures files are loaded:
      | deliveries.yml      |
    And the user "bob" is loaded:
      | email      | bob@coopcycle.org |
      | password   | 123456            |
    And the user "bob" has role "ROLE_STORE"
    And the store with name "Acme" belongs to user "bob"
    Given the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    When the user "bob" sends a "GET" request to "/api/tasks/1"
    Then the response status code should be 200
    And the response should be in JSON

  Scenario: Not enough permissions to create task
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And I send a "POST" request to "/api/tasks" with body:
      """
      {
        "type": "DROPOFF",
        "address": {
          "streetAddress": "101 Rue de la Paix, 75002 Paris",
          "geo": {
            "latitude": 48.870473,
            "longitude": 2.331933
          }
          "provider": null,
        },
        "doneAfter": "2018-12-24T23:30:00+01:00",
        "doneBefore": "2018-12-24T23:59:59+01:00"
      }
      """
    Then the response status code should be 401

  Scenario: Retrieve tasks filtered by date
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "sarah" has role "ROLE_COURIER"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/tasks?date=2018-12-01"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"2018-12-01T10:30:00+01:00",
            "before":"2018-12-01T11:00:00+01:00",
            "doneAfter":"2018-12-01T10:30:00+01:00",
            "doneBefore":"2018-12-01T11:00:00+01:00",
            "comments":"",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"sarah",
            "subcontract":null,
            "previous":null,
            "next":null,
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{
              "foo":"bar",
              "baz":"bat",
              "zero_waste":false
            },
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"},
            "createdAt":"@string@.isDateTime()"
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"2018-11-30T11:30:00+01:00",
            "before":"2018-12-02T12:00:00+01:00",
            "doneAfter":"2018-11-30T11:30:00+01:00",
            "doneBefore":"2018-12-02T12:00:00+01:00",
            "comments":"",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"sarah",
            "subcontract":null,
            "previous":null,
            "next":null,
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{"zero_waste":false},
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"},
            "createdAt":"@string@.isDateTime()"
          }
        ],
        "hydra:totalItems":2,
        "hydra:view":{
          "@id":"/api/tasks?date=2018-12-01",
          "@type":"hydra:PartialCollectionView"
        },
        "hydra:search":{
          "@type":"hydra:IriTemplate",
          "hydra:template":"/api/tasks{?date,assigned,organization}",
          "hydra:variableRepresentation":"BasicRepresentation",
          "hydra:mapping":@array@
        }
      }
      """

  Scenario: Retrieve tasks filtered by date for dispatcher without pagination
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "sarah" has role "ROLE_DISPATCHER"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/tasks?date=2024-12-01"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"PICKUP",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"2024-11-30T10:30:00+01:00",
            "before":"2024-12-01T11:00:00+01:00",
            "doneAfter":"2024-11-30T10:30:00+01:00",
            "doneBefore":"2024-12-01T11:00:00+01:00",
            "comments":"4 × SMALL\n",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"sarah",
            "subcontract":null,
            "previous":null,
            "next":"@string@.startsWith('/api/tasks')",
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{
              "delivery_position": 1,
              "@*@":"@*@"
            },
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [{
              "name": "SMALL",
              "type": "SMALL",
              "quantity": 4,
              "volume_per_package": 1,
              "short_code": "SM",
              "labels": @array@,
              "tasks": @array@
            }],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"}
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "doneAfter":"2024-12-01T12:00:00+01:00",
            "doneBefore":"2024-12-01T12:30:00+01:00",
            "after":"2024-12-01T12:00:00+01:00",
            "before":"2024-12-01T12:30:00+01:00",
            "comments":"",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":false,
            "assignedTo":null,
            "subcontract":null,
            "previous":null,
            "next":null,
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{"@*@":"@*@"},
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"}
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "doneAfter":"2024-12-01T12:00:00+01:00",
            "doneBefore":"2024-12-01T12:30:00+01:00",
            "after":"2024-12-01T12:00:00+01:00",
            "before":"2024-12-01T12:30:00+01:00",
            "comments":"",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"bob",
            "subcontract":null,
            "previous":null,
            "next":null,
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{"@*@":"@*@"},
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"}
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after": "2024-11-30T11:30:00+01:00",
            "before": "2024-12-02T12:00:00+01:00",
            "doneAfter": "2024-11-30T11:30:00+01:00",
            "doneBefore": "2024-12-02T12:00:00+01:00",
            "comments":"",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"sarah",
            "subcontract":null,
            "previous":"@string@.startsWith('/api/tasks')",
            "next":null,
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{
              "delivery_position": 2,
              "@*@":"@*@"
            },
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [{
              "name": "SMALL",
              "type": "SMALL",
              "quantity": 4,
              "volume_per_package": 1,
              "short_code": "SM",
              "labels": @array@,
              "tasks": @array@
            }],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"}
          }
        ],
        "hydra:totalItems":4,
        "hydra:view":{
          "@id":"/api/tasks?date=2024-12-01",
          "@type":"hydra:PartialCollectionView"
        },
        "hydra:search":{
          "@type":"hydra:IriTemplate",
          "hydra:template":"/api/tasks{?date,assigned,organization}",
          "hydra:variableRepresentation":"BasicRepresentation",
          "hydra:mapping":@array@
        }
      }
      """

  Scenario: Retrieve tasks filtered by date for dispatcher with pagination
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "sarah" has role "ROLE_DISPATCHER"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/tasks?date=2024-12-01&pagination=true&itemsPerPage=2&page=1"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"PICKUP",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"2024-11-30T10:30:00+01:00",
            "before":"2024-12-01T11:00:00+01:00",
            "doneAfter":"2024-11-30T10:30:00+01:00",
            "doneBefore":"2024-12-01T11:00:00+01:00",
            "comments":"4 × SMALL\n",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"sarah",
            "subcontract":null,
            "previous":null,
            "next":"@string@.startsWith('/api/tasks')",
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{
              "delivery_position": 1,
              "@*@":"@*@"
            },
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [{
              "name": "SMALL",
              "type": "SMALL",
              "quantity": 4,
              "volume_per_package": 1,
              "short_code": "SM",
              "labels": @array@,
              "tasks": @array@
            }],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"}
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "doneAfter":"2024-12-01T12:00:00+01:00",
            "doneBefore":"2024-12-01T12:30:00+01:00",
            "after":"2024-12-01T12:00:00+01:00",
            "before":"2024-12-01T12:30:00+01:00",
            "comments":"",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":false,
            "assignedTo":null,
            "subcontract":null,
            "previous":null,
            "next":null,
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{"@*@":"@*@"},
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"}
          }
        ],
        "hydra:totalItems":4,
        "hydra:view":{
          "@id":"/api/tasks?date=2024-12-01&itemsPerPage=2&pagination=true&page=1",
          "@type":"hydra:PartialCollectionView",
          "hydra:first":"/api/tasks?date=2024-12-01&itemsPerPage=2&pagination=true&page=1",
          "hydra:last":"/api/tasks?date=2024-12-01&itemsPerPage=2&pagination=true&page=2",
          "hydra:next":"/api/tasks?date=2024-12-01&itemsPerPage=2&pagination=true&page=2"
        },
        "hydra:search":{
          "@type":"hydra:IriTemplate",
          "hydra:template":"/api/tasks{?date,assigned,organization}",
          "hydra:variableRepresentation":"BasicRepresentation",
          "hydra:mapping":@array@
        }
      }
      """

  Scenario: Retrieve unassigned tasks filtered by date for dispatcher
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "sarah" has role "ROLE_DISPATCHER"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/tasks?date=2018-12-01&assigned=no"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"2018-12-01T12:00:00+01:00",
            "before":"2018-12-01T12:30:00+01:00",
            "doneAfter":"2018-12-01T12:00:00+01:00",
            "doneBefore":"2018-12-01T12:30:00+01:00",
            "comments":"",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":false,
            "assignedTo":null,
            "subcontract":null,
            "previous":null,
            "next":null,
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{"zero_waste":false},
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"}
          }
        ],
        "hydra:totalItems":1,
        "hydra:view":{
          "@id":"/api/tasks?assigned=no&date=2018-12-01",
          "@type":"hydra:PartialCollectionView"
        },
        "hydra:search":{
          "@type":"hydra:IriTemplate",
          "hydra:template":"/api/tasks{?date,assigned,organization}",
          "hydra:variableRepresentation":"BasicRepresentation",
          "hydra:mapping":@array@
        }
      }
      """

  Scenario: Retrieve tasks filtered by date for dispatcher+courier (GH #4125)
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" has role "ROLE_COURIER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/tasks?date=2018-12-01"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after":"2018-12-01T10:30:00+01:00",
            "before":"2018-12-01T11:00:00+01:00",
            "doneAfter":"2018-12-01T10:30:00+01:00",
            "doneBefore":"2018-12-01T11:00:00+01:00",
            "comments":"",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"sarah",
            "subcontract":null,
            "previous":null,
            "next":null,
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{
              "foo":"bar",
              "baz":"bat",
              "zero_waste":false
            },
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"}
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "doneAfter":"2018-12-01T12:00:00+01:00",
            "doneBefore":"2018-12-01T12:30:00+01:00",
            "after":"2018-12-01T12:00:00+01:00",
            "before":"2018-12-01T12:30:00+01:00",
            "comments":"",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":false,
            "assignedTo":null,
            "subcontract":null,
            "previous":null,
            "next":null,
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{"zero_waste":false},
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"}
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "doneAfter":"2018-12-01T12:00:00+01:00",
            "doneBefore":"2018-12-01T12:30:00+01:00",
            "after":"2018-12-01T12:00:00+01:00",
            "before":"2018-12-01T12:30:00+01:00",
            "comments":"",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"bob",
            "subcontract":null,
            "previous":null,
            "next":null,
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{"zero_waste":false},
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"}
          },
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "id":@integer@,
            "type":"DROPOFF",
            "status":"TODO",
            "address":{"@*@":"@*@"},
            "after": "2018-11-30T11:30:00+01:00",
            "before": "2018-12-02T12:00:00+01:00",
            "doneAfter": "2018-11-30T11:30:00+01:00",
            "doneBefore": "2018-12-02T12:00:00+01:00",
            "comments":"",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "isAssigned":true,
            "assignedTo":"sarah",
            "subcontract":null,
            "previous":null,
            "next":null,
            "group":null,
            "tags":[],
            "doorstep":false,
            "orgName":"",
            "images":[],
            "ref": null,
            "recurrenceRule":null,
            "metadata":{"zero_waste":false},
            "weight":null,
            "hasIncidents": false,
            "incidents": [],
            "packages": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "barcode":{"@*@":"@*@"}
          }
        ],
        "hydra:totalItems":4,
        "hydra:view":{
          "@id":"/api/tasks?date=2018-12-01",
          "@type":"hydra:PartialCollectionView"
        },
        "hydra:search":{
          "@type":"hydra:IriTemplate",
          "hydra:template":"/api/tasks{?date,assigned,organization}",
          "hydra:variableRepresentation":"BasicRepresentation",
          "hydra:mapping":@array@
        }
      }
      """

  Scenario: Retrieve order tasks with correct metadata
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "sarah" has role "ROLE_DISPATCHER"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/tasks?date=2025-05-28"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/Task",
        "@id": "/api/tasks",
        "@type": "hydra:Collection",
        "hydra:member": [
          {
            "@id": "/api/tasks/@string@",
            "@type": "Task",
            "id": "@integer@.greaterThan(0)",
            "type": "PICKUP",
            "status": "TODO",
            "address": {"@*@":"@*@"},
            "comments": "",
            "createdAt": "@string@.isDateTime()",
            "updatedAt": "@string@.isDateTime()",
            "group": null,
            "doorstep": false,
            "ref": null,
            "recurrenceRule": null,
            "metadata":{
              "foo": "bar",
              "baz": "bat",
              "delivery_position": 1,
              "zero_waste": false,
              "order_id": 1,
              "order_number": "A1",
              "order_total": "@integer@",
              "has_loopeat_returns": false
            },
            "weight": null,
            "incidents": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "tags": [],
            "after": "2025-05-28T10:30:00@string@",
            "before": "2025-05-28T11:00:00@string@",
            "doneAfter": "2025-05-28T10:30:00@string@",
            "doneBefore": "2025-05-28T11:00:00@string@",
            "isAssigned": true,
            "assignedTo": "sarah",
            "subcontract": null,
            "orgName": "Nodaiwa",
            "images": [],
            "hasIncidents": false,
            "previous": null,
            "next": "/api/tasks/@string@",
            "barcode": {"@*@":"@*@"},
            "packages": []
          },
          {
            "@id": "/api/tasks/@string@",
            "@type": "Task",
            "id": "@integer@.greaterThan(0)",
            "type": "DROPOFF",
            "status": "TODO",
            "address": {"@*@":"@*@"},
            "comments": "",
            "createdAt": "@string@.isDateTime()",
            "updatedAt": "@string@.isDateTime()",
            "group": null,
            "doorstep": false,
            "ref": null,
            "recurrenceRule": null,
            "metadata":{
              "delivery_position": 2,
              "zero_waste": false,
              "order_id": 1,
              "order_number": "A1",
              "order_total": "@integer@",
              "has_loopeat_returns": false
            },
            "weight": null,
            "incidents": [],
            "emittedCo2": "@integer@",
            "traveledDistanceMeter": "@integer@",
            "tags": [],
            "after": "2025-05-28T11:30:00@string@",
            "before": "2025-05-28T12:00:00@string@",
            "doneAfter": "2025-05-28T11:30:00@string@",
            "doneBefore": "2025-05-28T12:00:00@string@",
            "isAssigned": true,
            "assignedTo": "sarah",
            "subcontract": null,
            "orgName": "Nodaiwa",
            "images": [],
            "hasIncidents": false,
            "previous": "/api/tasks/@string@",
            "next": null,
            "barcode": {"@*@":"@*@"},
            "packages": []
          }
        ],
        "hydra:totalItems": 2,
        "hydra:view":{
          "@id": "/api/tasks?date=2025-05-28",
          "@type": "hydra:PartialCollectionView"
        },
        "hydra:search": {"@*@":"@*@"}
      }
      """

  Scenario: Retrieve courier assigned tasks with correct metadata
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "sarah" has role "ROLE_COURIER"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/tasks/2025-05-28"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/TaskList",
        "@id": "@string@.startsWith('/api/task_lists/')",
        "id": "@integer@",
        "@type": "TaskList",
        "items": [
          {
            "@id": "/api/tasks/@string@",
            "@context": "/api/contexts/Task",
            "@type": "Task",
            "id": "@integer@.greaterThan(0)",
            "type": "PICKUP",
            "status": "TODO",
            "address": {"@*@":"@*@"},
            "after": "2025-05-28T10:30:00@string@",
            "before": "2025-05-28T11:00:00@string@",
            "doneAfter": "2025-05-28T10:30:00@string@",
            "doneBefore": "2025-05-28T11:00:00@string@",
            "comments": "",
            "updatedAt": "@string@.isDateTime()",
            "previous": null,
            "tags": [],
            "doorstep": false,
            "metadata": {
              "delivery_position": 1,
              "order_id": 1,
              "order_number": "A1",
              "order_total": "@integer@",
              "zero_waste": false,
              "has_loopeat_returns": false
            },
            "weight": null,
            "hasIncidents": false,
            "orgName": "Nodaiwa",
            "next": "/api/tasks/@string@",
            "packages": [],
            "createdAt": "@string@.isDateTime()"
          },
          {
            "@id": "/api/tasks/@string@",
            "@context": "/api/contexts/Task",
            "@type": "Task",
            "id": "@integer@.greaterThan(0)",
            "type": "DROPOFF",
            "status": "TODO",
            "address": {"@*@":"@*@"},
            "after": "2025-05-28T11:30:00@string@",
            "before": "2025-05-28T12:00:00@string@",
            "doneAfter": "2025-05-28T11:30:00@string@",
            "doneBefore": "2025-05-28T12:00:00@string@",
            "comments": "",
            "updatedAt": "@string@.isDateTime()",
            "previous": "/api/tasks/@string@",
            "tags": [],
            "doorstep": false,
            "metadata": {
              "delivery_position": 2,
              "order_id": 1,
              "order_number": "A1",
              "order_total": "@integer@",
              "zero_waste": false,
              "has_loopeat_returns": false
            },
            "weight": null,
            "hasIncidents": false,
            "orgName": "Nodaiwa",
            "next": null,
            "packages": [],
            "createdAt": "@string@.isDateTime()"
          }
        ],
        "distance": "@integer@",
        "duration": "@integer@",
        "polyline": "@string@",
        "date": "2025-05-28",
        "username": "sarah",
        "createdAt": "@string@.isDateTime()",
        "updatedAt": "@string@.isDateTime()"
      }
      """

  Scenario: Duplicate task
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "sarah" has role "ROLE_ADMIN"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/tasks/1/duplicate" with body:
      """
      {}
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"@string@.startsWith('/api/tasks')",
        "@type":"Task",
        "id":@integer@,
        "type":"DROPOFF",
        "status":"TODO",
        "address":{"@*@":"@*@"},
        "after":"2018-12-01T10:30:00+01:00",
        "before":"2018-12-01T11:00:00+01:00",
        "doneAfter":"2018-12-01T10:30:00+01:00",
        "doneBefore":"2018-12-01T11:00:00+01:00",
        "comments":"",
        "createdAt":"@string@.isDateTime()",
        "updatedAt":"@string@.isDateTime()",
        "isAssigned":false,
        "assignedTo":null,
        "subcontract":null,
        "previous":null,
        "next":null,
        "group":null,
        "tags":[],
        "doorstep":false,
        "orgName":"",
        "images":[],
        "ref": null,
        "recurrenceRule":null,
        "metadata":{"zero_waste":false},
        "weight":null,
        "hasIncidents": false,
        "incidents": [],
        "packages": [],
        "emittedCo2": "@integer@",
        "traveledDistanceMeter": "@integer@",
        "barcode":{"@*@":"@*@"}
      }
      """

  Scenario: Cannot edit task type
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "sarah" has role "ROLE_ADMIN"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/tasks/5" with body:
      """
      {
        "type": "PICKUP"
      }
      """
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
            "propertyPath":"type",
            "message":@string@,
            "code":null
          }
        ]
      }
      """

  Scenario: Can edit task type
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "sarah" has role "ROLE_ADMIN"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/tasks/1" with body:
      """
      {
        "type": "PICKUP"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON

  Scenario: Can't edit task status
    Given the fixtures files are loaded:
      | deliveries.yml      |
    And the store with name "Acme" has an OAuth client named "Acme"
    And the OAuth client with name "Acme" has an access token
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "PUT" request to "/api/deliveries/1" with body:
      """
      {
        "pickup": {
          "status": "DONE"
        }
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Delivery",
        "@id":"/api/deliveries/1",
        "@type":"http://schema.org/ParcelDelivery",
        "id":1,
        "distance":@integer@,
        "duration":@integer@,
        "polyline":@string@,
        "metadata": {"@*@": "@*@"},
        "pickup":{
          "@id":@string@,
          "@type":"Task",
          "id":@integer@,
          "type":"PICKUP",
          "status":"TODO",
          "address":{"@*@":"@*@"},
          "doneAfter":"2019-11-12T18:00:00+01:00",
          "doneBefore":"2019-11-12T18:30:00+01:00",
          "comments":"",
          "after":"2019-11-12T18:00:00+01:00",
          "before":"2019-11-12T18:30:00+01:00",
          "createdAt":"@string@.isDateTime()",
          "tags": [],
          "metadata": {"@*@": "@*@"},
          "weight":null,
          "packages":[],
          "barcode":{"@*@":"@*@"}
        },
        "dropoff":{
          "@id":@string@,
          "@type":"Task",
          "id":@integer@,
          "type":"DROPOFF",
          "status":"TODO",
          "address":{"@*@":"@*@"},
          "doneAfter":"2019-11-12T19:00:00+01:00",
          "doneBefore":"2019-11-12T19:30:00+01:00",
          "comments":"",
          "after":"2019-11-12T19:00:00+01:00",
          "before":"2019-11-12T19:30:00+01:00",
          "createdAt":"@string@.isDateTime()",
          "tags": [],
          "metadata": {"@*@": "@*@"},
          "weight":null,
          "packages":[],
          "barcode":{"@*@":"@*@"}
        },
        "tasks":@array@,
        "trackingUrl": @string@,
        "order": null
      }
      """

  Scenario: Can complete pickup & dropoff
    Given the fixtures files are loaded:
      | deliveries.yml      |
    And the store with name "Acme" has an OAuth client named "Acme"
    And the OAuth client with name "Acme" has an access token
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "PUT" request to "/api/deliveries/1/pick" with body:
      """
      {
        "comments": "no problem"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Delivery",
        "@id":"/api/deliveries/1/pick",
        "@type":"http://schema.org/ParcelDelivery",
        "id":1,
        "distance":@integer@,
        "duration":@integer@,
        "polyline":@string@,
        "metadata": {"@*@": "@*@"},
        "pickup":{
          "@id":@string@,
          "@type":"Task",
          "id":@integer@,
          "type":"PICKUP",
          "status":"DONE",
          "address":{"@*@":"@*@"},
          "doneAfter":"2019-11-12T18:00:00+01:00",
          "doneBefore":"2019-11-12T18:30:00+01:00",
          "comments":"",
          "after":"2019-11-12T18:00:00+01:00",
          "before":"2019-11-12T18:30:00+01:00",
          "createdAt":"@string@.isDateTime()",
          "tags": [],
          "metadata": {"@*@": "@*@"},
          "weight":null,
          "packages":[],
          "barcode":{"@*@":"@*@"}
        },
        "dropoff":{
          "@id":@string@,
          "@type":"Task",
          "id":@integer@,
          "type":"DROPOFF",
          "status":"TODO",
          "address":{"@*@":"@*@"},
          "doneAfter":"2019-11-12T19:00:00+01:00",
          "doneBefore":"2019-11-12T19:30:00+01:00",
          "comments":"",
          "after":"2019-11-12T19:00:00+01:00",
          "before":"2019-11-12T19:30:00+01:00",
          "createdAt":"@string@.isDateTime()",
          "tags": [],
          "metadata": {"@*@": "@*@"},
          "weight":null,
          "packages":[],
          "barcode":{"@*@":"@*@"}
        },
        "tasks":@array@,
        "trackingUrl": @string@,
        "order": null
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "PUT" request to "/api/deliveries/1/drop" with body:
      """
      {
        "comments": "no problem"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Delivery",
        "@id":"/api/deliveries/1/drop",
        "@type":"http://schema.org/ParcelDelivery",
        "id":1,
        "distance":@integer@,
        "duration":@integer@,
        "polyline":@string@,
        "metadata": {"@*@": "@*@"},
        "pickup":{
          "@id":@string@,
          "@type":"Task",
          "id":@integer@,
          "status":"DONE",
          "type":"PICKUP",
          "address":{"@*@":"@*@"},
          "doneAfter":"2019-11-12T18:00:00+01:00",
          "doneBefore":"2019-11-12T18:30:00+01:00",
          "comments":"",
          "after":"2019-11-12T18:00:00+01:00",
          "before":"2019-11-12T18:30:00+01:00",
          "createdAt":"@string@.isDateTime()",
          "tags": [],
          "metadata": {"@*@": "@*@"},
          "weight":null,
          "packages":[],
          "barcode":{"@*@":"@*@"}
        },
        "dropoff":{
          "@id":@string@,
          "@type":"Task",
          "id":@integer@,
          "status":"DONE",
          "type":"DROPOFF",
          "address":{"@*@":"@*@"},
          "doneAfter":"2019-11-12T19:00:00+01:00",
          "doneBefore":"2019-11-12T19:30:00+01:00",
          "comments":"",
          "after":"2019-11-12T19:00:00+01:00",
          "before":"2019-11-12T19:30:00+01:00",
          "createdAt":"@string@.isDateTime()",
          "tags": [],
          "metadata": {"@*@": "@*@"},
          "weight":null,
          "packages":[],
          "barcode":{"@*@":"@*@"}
        },
        "tasks":@array@,
        "trackingUrl": @string@,
        "order": null
      }
      """

  Scenario: Import tasks with CSV format
    Given the fixtures files are loaded:
      | stores.yml          |
      | tags.yml            |
    Given the store with name "Acme" has an OAuth client named "Acme"
    And the OAuth client with name "Acme" has an access token
    When I add "Content-Type" header equal to "text/csv"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "POST" request to "/api/tasks/import" with body:
      """
      type,address.streetAddress,address.telephone,address.name,after,before,tags
      pickup,"44, rue de Rivoli Paris",,Foo,2018-02-15 09:00,2018-02-15 10:00,"important"
      dropoff,"24, Rue de la Paix Paris",,Bar,2018-02-15 09:00,2018-02-15 10:00,"important fragile"
      dropoff,"101, Rue de la Paix Paris",,Baz,2018-02-15 10:00,2018-02-15 11:00,"fragile"
      dropoff,"52, rue de Rivoli Paris",,Bat,2018-02-15 11:30,2018-02-15 12:00,
      """
    Then the response status code should be 201
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskGroup",
        "@id":"/api/task_groups/1",
        "@type":"TaskGroup",
        "id": 1,
        "name":@string@,
        "tasks":[
          "@string@.matchRegex('#/api/tasks/[0-9]+#')",
          "@string@.matchRegex('#/api/tasks/[0-9]+#')",
          "@string@.matchRegex('#/api/tasks/[0-9]+#')",
          "@string@.matchRegex('#/api/tasks/[0-9]+#')"
        ]
      }
      """
    And all the tasks should belong to organization with name "Acme"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "GET" request to "/api/tasks/1"
    Then the response status code should be 200

  Scenario: Import tasks with CSV format (one line)
    Given the fixtures files are loaded:
      | stores.yml          |
      | tags.yml            |
    Given the store with name "Acme" has an OAuth client named "Acme"
    And the OAuth client with name "Acme" has an access token
    When I add "Content-Type" header equal to "text/csv"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "POST" request to "/api/tasks/import" with body:
      """
      type,address.streetAddress,address.telephone,address.name,after,before,tags
      pickup,"44, rue de Rivoli Paris",,Foo,2018-02-15 09:00,2018-02-15 10:00,"important"
      """
    Then the response status code should be 201
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskGroup",
        "@id":"/api/task_groups/1",
        "@type":"TaskGroup",
        "id": 1,
        "name":@string@,
        "tasks":[
          "@string@.matchRegex('#/api/tasks/[0-9]+#')"
        ]
      }
      """
    And all the tasks should belong to organization with name "Acme"

  Scenario: Import tasks with CSV format with duplicate ref
    Given the fixtures files are loaded:
      | stores.yml          |
    Given the store with name "Acme" has an OAuth client named "Acme"
    And the OAuth client with name "Acme" has an access token
    When I add "Content-Type" header equal to "text/csv"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "POST" request to "/api/tasks/import" with body:
      """
      type,address.streetAddress,address.telephone,address.name,after,before,ref
      pickup,"44, rue de Rivoli Paris",,Foo,2018-02-15 09:00,2018-02-15 10:00,123456
      dropoff,"24, Rue de la Paix Paris",,Bar,2018-02-15 09:00,2018-02-15 10:00,123456
      """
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
            "propertyPath":"tasks[1]",
            "message":@string@,
            "code":null
          }
        ]
      }
      """

  Scenario: Import tasks with CSV format with existing ref
    Given the fixtures files are loaded:
      | stores.yml          |
    Given the store with name "Acme" has an OAuth client named "Acme"
    And the OAuth client with name "Acme" has an access token
    And a task with ref "123456" exists and is attached to store with name "Acme"
    When I add "Content-Type" header equal to "text/csv"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "POST" request to "/api/tasks/import" with body:
      """
      type,address.streetAddress,address.telephone,address.name,after,before,ref
      pickup,"44, rue de Rivoli Paris",,Foo,2018-02-15 09:00,2018-02-15 10:00,654321
      dropoff,"24, Rue de la Paix Paris",,Bar,2018-02-15 09:00,2018-02-15 10:00,123456
      """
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
            "propertyPath":"tasks[1].ref",
            "message":@string@,
            "code":@string@
          }
        ]
      }
      """

  Scenario: Authorized to retrieve task group
    Given the fixtures files are loaded:
      | stores.yml          |
    Given the store with name "Acme" has imported tasks:
      | type    | address.streetAddress                 | after            | before           |
      | pickup  | 44, rue de Rivoli Paris                | 2018-02-15 09:00 | 2018-02-15 10:00 |
      | dropoff | 24, Rue de la Paix Paris | 2018-02-15 09:00 | 2018-02-15 10:00 |
    Given the store with name "Acme" has an OAuth client named "Acme"
    And the OAuth client with name "Acme" has an access token
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "GET" request to "/api/task_groups/1"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskGroup",
        "@id":"/api/task_groups/1",
        "@type":"TaskGroup",
        "id": 1,
        "name":@string@,
        "tasks":[
          "@string@.matchRegex('#/api/tasks/[0-9]+#')",
          "@string@.matchRegex('#/api/tasks/[0-9]+#')"
        ]
      }
      """

  Scenario: Not authorized to retrieve task group
    Given the fixtures files are loaded:
      | stores.yml          |
    Given the store with name "Acme" has imported tasks:
      | type    | address.streetAddress                 | after            | before           |
      | pickup  | 44, rue de Rivoli Paris                | 2018-02-15 09:00 | 2018-02-15 10:00 |
      | dropoff | 24, Rue de la Paix Paris | 2018-02-15 09:00 | 2018-02-15 10:00 |
    Given the store with name "Acme2" has an OAuth client named "Acme2"
    And the OAuth client with name "Acme2" has an access token
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme2" sends a "GET" request to "/api/task_groups/1"
    Then the response status code should be 403

  Scenario: Create task with invalid address
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/tasks" with body:
      """
      {
        "address": {"provider": null},
        "doneAfter": "2020-09-01T13:53:29.536Z",
        "doneBefore": "2020-09-01T14:23:29.537Z"
      }
      """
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
              "propertyPath":"address.geo",
              "message":@string@,
              "code":@string@
            },
            {
              "propertyPath":"address.streetAddress",
              "message":@string@,
              "code":@string@
            }
         ]
      }
      """

  Scenario: Create and update task group
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/task_groups" with body:
      """
      {
        "name": "Fancy group",
        "tasks": [
          "/api/tasks/1",
          "/api/tasks/2"
        ]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskGroup",
        "@id":"/api/task_groups/1",
        "@type":"TaskGroup",
        "id": 1,
        "name":"Fancy group",
        "tasks":"@array@.count(2)"
      }
      """
    When the user "bob" is authenticated
    And I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/task_groups/1" with body:
      """
      {
        "name": "New name group",
        "tasks": [
          "/api/tasks/1",
          "/api/tasks/2"
        ]
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskGroup",
        "@id":"/api/task_groups/1",
        "@type":"TaskGroup",
        "id": 1,
        "name":"New name group",
        "tasks":"@array@.count(2)"
      }
      """

  Scenario: Create and update task group
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "bob" has role "ROLE_ADMIN"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/task_groups" with body:
      """
      {
        "name": "Fancy group",
        "tasks": [
          "/api/tasks/1",
          "/api/tasks/2"
        ]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskGroup",
        "@id":"/api/task_groups/1",
        "@type":"TaskGroup",
        "id": 1,
        "name":"Fancy group",
        "tasks":"@array@.count(2)"
      }
      """
    When the user "bob" is authenticated
    And I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/task_groups/1" with body:
      """
      {
        "name": "New name group",
        "tasks": [
          "/api/tasks/1",
          "/api/tasks/2"
        ]
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskGroup",
        "@id":"/api/task_groups/1",
        "@type":"TaskGroup",
        "id": 1,
        "name":"New name group",
        "tasks":"@array@.count(2)"
      }
      """

  Scenario: Authorized to retrieve task events
    Given the fixtures files are loaded:
      | stores.yml          |
    Given the store with name "Acme" has imported tasks:
      | type    | address.streetAddress                 | after            | before           |
      | pickup  | 44, rue de Rivoli Paris                | 2018-02-15 09:00 | 2018-02-15 10:00 |
      | dropoff | 24, Rue de la Paix Paris | 2018-02-15 09:00 | 2018-02-15 10:00 |
    Given the store with name "Acme" has an OAuth client named "Acme"
    And the OAuth client with name "Acme" has an access token
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "GET" request to "/api/tasks/1/events"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/1/events",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@id":"/api/task_events/1",
            "@type":"TaskEvent",
            "name":"task:created",
            "data":[],
            "createdAt":"@string@.isDateTime()"
          }],
        "hydra:totalItems":1,
        "hydra:search":{
          "@*@":"@*@"
        }
      }
      """

  Scenario: Import tasks with CSV format (async)
    Given the fixtures files are loaded:
      | stores.yml          |
      | tags.yml            |
    Given the store with name "Acme" has an OAuth client named "Acme"
    And the OAuth client with name "Acme" has an access token
    When I add "Content-Type" header equal to "text/csv"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "POST" request to "/api/tasks/import_async" with body:
      """
      type,address.streetAddress,address.telephone,address.name,after,before,tags
      pickup,"44, rue de Rivoli Paris",,Foo,2018-02-15 09:00,2018-02-15 10:00,"important"
      dropoff,"24, Rue de la Paix Paris",,Bar,2018-02-15 09:00,2018-02-15 10:00,"important fragile"
      dropoff,"101, Rue de la Paix Paris",,Baz,2018-02-15 10:00,2018-02-15 11:00,"fragile"
      dropoff,"52, rue de Rivoli Paris",,Bat,2018-02-15 11:30,2018-02-15 12:00,
      """
    Then the response status code should be 201
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskImportQueue",
        "@id":"/api/task_import_queues/1",
        "@type":"TaskImportQueue"
      }
      """

  Scenario: Restore a cancelled task
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "sarah" has role "ROLE_ADMIN"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/tasks/1/cancel" with body:
    """
      {}
    """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"@string@.startsWith('/api/tasks')",
        "@type":"Task",
        "id":@integer@,
        "type":"DROPOFF",
        "status":"CANCELLED",
        "address":{"@*@":"@*@"},
        "after":"2018-12-01T10:30:00+01:00",
        "before":"2018-12-01T11:00:00+01:00",
        "doneAfter":"2018-12-01T10:30:00+01:00",
        "doneBefore":"2018-12-01T11:00:00+01:00",
        "comments":"",
        "createdAt":"@string@.isDateTime()",
        "updatedAt":"@string@.isDateTime()",
        "isAssigned":true,
        "assignedTo":"sarah",
        "subcontract":null,
        "previous":null,
        "next":null,
        "group":null,
        "tags":@array@,
        "doorstep":false,
        "orgName":"",
        "images":[],
        "ref": null,
        "recurrenceRule":null,
        "metadata":{"@*@":"@*@"},
        "weight":null,
        "hasIncidents": false,
        "incidents": [],
        "packages": [],
        "emittedCo2": "@integer@",
        "traveledDistanceMeter": "@integer@",
        "barcode":{"@*@":"@*@"}
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/tasks/1/restore" with body:
    """
      {}
    """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"@string@.startsWith('/api/tasks')",
        "@type":"Task",
        "id":@integer@,
        "type":"DROPOFF",
        "status":"TODO",
        "address":{"@*@":"@*@"},
        "after":"2018-12-01T10:30:00+01:00",
        "before":"2018-12-01T11:00:00+01:00",
        "doneAfter":"2018-12-01T10:30:00+01:00",
        "doneBefore":"2018-12-01T11:00:00+01:00",
        "comments":"",
        "createdAt":"@string@.isDateTime()",
        "updatedAt":"@string@.isDateTime()",
        "isAssigned":true,
        "assignedTo":"sarah",
        "subcontract":null,
        "previous":null,
        "next":null,
        "group":null,
        "tags":@array@,
        "doorstep":false,
        "orgName":"",
        "images":[],
        "ref": null,
        "recurrenceRule":null,
        "metadata":{"@*@":"@*@"},
        "weight":null,
        "hasIncidents": false,
        "incidents": [],
        "packages": [],
        "emittedCo2": "@integer@",
        "traveledDistanceMeter": "@integer@",
        "barcode":{"@*@":"@*@"}
      }
      """

  Scenario: Doesn't double package quantity
    Given the fixtures files are loaded:
      | dispatch.yml        |
    And the user "sarah" has role "ROLE_ADMIN"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/tasks/9" with body:
      """
      {
        "packages": [
          {
            "type":"SMALL",
            "quantity": 4
          }
        ]
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
         "packages":[
            {
              "type":"SMALL",
              "name":"SMALL",
              "quantity":4,
              "volume_per_package": 1,
              "short_code": "SM",
              "labels":@array@,
              "tasks":@array@
            }
         ],
         "@*@": "@*@"
      }
      """

  Scenario: Can update address.name & comments
    Given the fixtures files are loaded:
      | stores.yml          |
    Given the store with name "Acme" has imported tasks:
      | type    | address.streetAddress                 | after            | before           |
      | pickup  | 44, rue de Rivoli Paris                | 2018-02-15 09:00 | 2018-02-15 10:00 |
      | dropoff | 24, Rue de la Paix Paris | 2018-02-15 09:00 | 2018-02-15 10:00 |
    Given the store with name "Acme" has an OAuth client named "Acme"
    And the OAuth client with name "Acme" has an access token
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "PUT" request to "/api/tasks/1/bio_deliver" with body:
      """
      {
        "address": {
          "name": "Foo"
        , "provider": null},
        "comments": "Lorem ipsum"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "address":{
          "name": "Foo",
          "@*@": "@*@"
        },
        "comments": "Lorem ipsum",
        "@*@": "@*@"
      }
      """

  Scenario: Mark multiple tasks as done
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with ids "1,2" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/done" with body:
      """
      {
        "tasks": [
          "/api/tasks/1",
          "/api/tasks/2"
        ]
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
        {
          "success": [
            {
              "@id":"/api/tasks/1",
              "@type":"Task",
              "id":1,
              "status": "DONE",
              "isAssigned": true,
              "assignedTo": "bob",
              "@*@":"@*@"
            },
            {
              "@id":"/api/tasks/2",
              "@type":"Task",
              "id":2,
              "status": "DONE",
              "isAssigned": true,
              "assignedTo": "bob",
              "@*@":"@*@"
            }
          ],
          "failed": []
        }
      """

  Scenario: Mark multiple tasks as done when they are in the same delivery and in wrong order regarding database IDs
    Given the fixtures files are loaded:
      | mark_as_done_in_delivery.yml |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/done" with body:
      """
      {
        "tasks": [
          "/api/tasks/1",
          "/api/tasks/2",
          "/api/tasks/3"
        ]
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
       "success": [
           {
               "@context": "/api/contexts/Task",
               "@id": "/api/tasks/1",
               "@type": "Task",
               "id": 1,
               "@*@":"@*@"
           },
           {
               "@context": "/api/contexts/Task",
               "@id": "/api/tasks/3",
               "@type": "Task",
               "id": 3,
               "@*@":"@*@"
           },
           {
               "@context": "/api/contexts/Task",
               "@id": "/api/tasks/2",
               "@type": "Task",
               "id": 2,
              "@*@":"@*@"
           }
       ],
       "failed": []
      }
      """

  Scenario: Mark one tasks as done and another one as failed
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/done" with body:
      """
      {
        "tasks": [
          "/api/tasks/1",
          "/api/tasks/5"
        ]
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
        {
          "success": [
            {
              "@id":"/api/tasks/1",
              "@type":"Task",
              "id":1,
              "status": "DONE",
              "@*@":"@*@"
            }
          ],
          "failed": {
            "/api/tasks/5": @string@
          }
        }
      """

  Scenario: Assign images to multiple tasks
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/images" with body:
      """
      {
        "tasks": [
          "/api/tasks/1",
          "/api/tasks/2"
        ],
        "images": [
          "/api/task_images/1",
          "/api/task_images/2"
        ]
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
        {
          "@context":"/api/contexts/Task",
          "@id":"/api/tasks/images",
          "@type":"hydra:Collection",
          "hydra:member": [
            {
              "@id":"/api/tasks/1",
              "@type":"Task",
              "id":1,
              "images": "@array@.count(2)",
              "@*@":"@*@"
            },
            {
              "@id":"/api/tasks/2",
              "@type":"Task",
              "id":2,
              "images": "@array@.count(2)",
              "@*@":"@*@"
            }
          ],
          "hydra:totalItems": 2,
          "@*@":"@*@"
        }
      """

  Scenario: Upload image
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "multipart/form-data"
    And the user "bob" sends a "POST" request to "/api/task_images" with parameters:
      | key      | value              |
      | file     | @beer.jpg |
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskImage",
        "@id":@string@,
        "@type":"http://schema.org/MediaObject",
        "imageName":@string@,
        "type":null,
        "thumbnail":@string@
      }
      """

  Scenario: Upload image with wrong format
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "multipart/form-data"
    And the user "bob" sends a "POST" request to "/api/task_images" with parameters:
      | key      | value           |
      | file     | @at3_1m4_01.tif |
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
            "propertyPath":"file",
            "message":@string@,
            "code":"744f00bc-4389-4c74-92de-9a43cde55534"
          }
        ]
      }
      """

  Scenario: Upload image with task in header
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "multipart/form-data"
    When I add "X-Attach-To" header equal to "/api/tasks/1"
    And the user "bob" sends a "POST" request to "/api/task_images" with parameters:
      | key      | value              |
      | file     | @beer.jpg |
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskImage",
        "@id":@string@,
        "@type":"http://schema.org/MediaObject",
        "imageName":@string@,
        "type":null,
        "thumbnail":@string@
      }
      """

  Scenario: Upload image with tasks in header
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "multipart/form-data"
    When I add "X-Attach-To" header equal to "/api/tasks/1;/api/tasks/2"
    And the user "bob" sends a "POST" request to "/api/task_images" with parameters:
      | key      | value              |
      | file     | @beer.jpg |
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskImage",
        "@id":@string@,
        "@type":"http://schema.org/MediaObject",
        "imageName":@string@,
        "type":null,
        "thumbnail":@string@
      }
      """

  Scenario: Upload signature with tasks in header
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "multipart/form-data"
    When I add "X-Attach-To" header equal to "/api/tasks/1;/api/tasks/2"
    And the user "bob" sends a "POST" request to "/api/task_images" with parameters:
      | key      | value     |
      | file     | @beer.jpg |
      | type     | signature |
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskImage",
        "@id":@string@,
        "@type":"http://schema.org/MediaObject",
        "imageName":@string@,
        "type":"signature",
        "thumbnail":@string@
      }
      """
    Given the user "admin" is loaded:
      | email      | admin@coopcycle.org |
      | password   | 123456              |
    And the user "admin" has role "ROLE_ADMIN"
    And the user "admin" is authenticated
    And I add "Accept" header equal to "application/ld+json"
    When the user "admin" sends a "GET" request to "/api/tasks/2"
    Then the response status code should be 200
    And the JSON node "images[0].type" should be equal to "signature"

  Scenario: Upload signature with type in header
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "multipart/form-data"
    When I add "X-Attach-To" header equal to "/api/tasks/1"
    When I add "X-Pod-Type" header equal to "signature"
    And the user "bob" sends a "POST" request to "/api/task_images" with parameters:
      | key      | value     |
      | file     | @beer.jpg |
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON node "type" should be equal to "signature"

  Scenario: Upload image with unknown type
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "multipart/form-data"
    And the user "bob" sends a "POST" request to "/api/task_images" with parameters:
      | key      | value     |
      | file     | @beer.jpg |
      | type     | selfie    |
    Then the response status code should be 400

  Scenario: Only authorized users can retrieve a task image
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the courier "sarah" is loaded:
      | email     | sarah@coopcycle.org |
      | password  | 123456              |
      | telephone | 0033612345678       |
    And the user "bob" is authenticated
    And the user "sarah" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "multipart/form-data"
    And I add "X-Attach-To" header equal to "/api/tasks/2"
    And the user "bob" sends a "POST" request to "/api/task_images" with parameters:
      | key      | value     |
      | file     | @beer.jpg |
    Then the response status code should be 201
    And the IRI of the last response is remembered
    Given I add "Accept" header equal to "application/ld+json"
    When the user "bob" sends a "GET" request to the remembered IRI
    Then the response status code should be 200
    When the user "sarah" sends a "GET" request to the remembered IRI
    Then the response status code should be 403
    Given the user "sarah" has role "ROLE_DISPATCHER"
    And the user "sarah" is authenticated
    When the user "sarah" sends a "GET" request to the remembered IRI
    Then the response status code should be 200

  Scenario: Task image not attached to a task can't be retrieved by other couriers
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the courier "sarah" is loaded:
      | email     | sarah@coopcycle.org |
      | password  | 123456              |
      | telephone | 0033612345678       |
    And the user "bob" is authenticated
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "multipart/form-data"
    And the user "bob" sends a "POST" request to "/api/task_images" with parameters:
      | key      | value     |
      | file     | @beer.jpg |
    Then the response status code should be 201
    And the IRI of the last response is remembered
    Given I add "Accept" header equal to "application/ld+json"
    When the user "sarah" sends a "GET" request to the remembered IRI
    Then the response status code should be 403

  Scenario: Retrieve custom failure reasons
    Given the fixtures files are loaded:
      | tasks.yml            |
      | stores_with_orgs.yml |
      | failure_reasons.yml  |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    And the task with id "2" belongs to organization with name "Acme"
    And the store with name "Acme" has failure reason set "Default"
    When the user "bob" sends a "GET" request to "/api/tasks/2/failure_reasons"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2/failure_reasons",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@type":"FailureReason",
            "@id": @string@,
            "code":"DAMAGED",
            "description":"Damaged",
            "metadata":[]
          },
          {
            "@type":"FailureReason",
            "@id": @string@,
            "code":"REFUSED",
            "description":"Refused",
            "metadata":[]
          }],
        "hydra:totalItems":2,
        "hydra:search":{
          "@type":"hydra:IriTemplate",
          "hydra:template":"/api/tasks/2/failure_reasons{?date,assigned,organization}",
          "hydra:variableRepresentation":"BasicRepresentation",
          "hydra:mapping":@array@
        }
      }
      """

  Scenario: Retrieve default failure reasons
    Given the fixtures files are loaded:
      | tasks.yml            |
      | stores_with_orgs.yml |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    And the task with id "2" belongs to organization with name "Acme"
    And the store with name "Acme" has failure reason set "Default"
    When the user "bob" sends a "GET" request to "/api/tasks/2/failure_reasons"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2/failure_reasons",
        "@type":"hydra:Collection",
        "hydra:member":@array@,
        "hydra:totalItems":22,
        "hydra:search":{
          "@*@":"@*@"
        }
      }
      """

  Scenario: Retrieve task incidents
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/incidents" with body:
      """
      {
        "description": "Package damaged",
        "failureReasonCode": "DAMAGED",
        "task": "/api/tasks/2"
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/tasks/2/incidents"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2/incidents",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@type":"Incident",
            "@id":"@string@.startsWith('/api/incidents')",
            "id":@integer@,
            "title":"Endommagé",
            "status":"OPEN",
            "priority":@integer@,
            "task":{"id":2,"status":"@string@","type":"@string@"},
            "author":{"id":@integer@,"username":@string@},
            "delivery":{"id":null},
            "order":{"id":null,"restaurant":{"id":null,"name":null},"customer":{"id":null,"username":null}},
            "store":{"id":null,"name":null},
            "failureReasonCode":"DAMAGED",
            "description":"Package damaged",
            "images":[],
            "events":[],
            "createdBy":"@string@.startsWith('/api/users')",
            "createdAt":"@string@.isDateTime()",
            "updatedAt":"@string@.isDateTime()",
            "tags":[],
            "metadata":{"@*@":"@*@"}
          }
        ],
        "hydra:totalItems":1,
        "hydra:search":{
          "@type":"hydra:IriTemplate",
          "hydra:template":"/api/tasks/2/incidents{?date,assigned,organization}",
          "hydra:variableRepresentation":"BasicRepresentation",
          "hydra:mapping":@array@
        }
      }
      """

  Scenario: Not authorized to retrieve task incidents
    Given the fixtures files are loaded:
      | tasks.yml           |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the courier "sarah" is loaded:
      | email     | sarah@coopcycle.org |
      | password  | 123456              |
      | telephone | 0033612345678       |
    And the user "sarah" is authenticated
    And the tasks with comments matching "#bob" are assigned to "bob"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/tasks/2/incidents"
    Then the response status code should be 403
    And the response should be in JSON

  Scenario: Cancel the last task - order should be cancelled
    Given the fixtures files are loaded:
      | task_manager_one_non_cancelled.yml |
    And the user "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    And the database entity "AppBundle\Entity\Sylius\Order" should have a property "state" with value "new"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/2/cancel" with body:
      """
      {}
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2",
        "@type":"Task",
        "id":2,
        "type":"PICKUP",
        "status":"CANCELLED",
        "@*@":"@*@"
      }
      """
    And the database entity "AppBundle\Entity\Sylius\Order" should have a property "state" with value "cancelled"

  Scenario: Cancel one task in multi-dropoff order with task pricing - order stays new and price recalculated
    Given the fixtures files are loaded with purge:
      | setup_default.yml |
    Given the fixtures files are loaded:
      | user_dispatcher.yml                    |
      | store_with_task_pricing.yml            |
      | package_delivery_order_multi_dropoff.yml |
    And the user "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    And the database entity "AppBundle\Entity\Sylius\Order" with id "1" should have a property "state" with value "new"
    And the database entity "AppBundle\Entity\Sylius\Order" with id "1" should have a property "total" with value "899"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/1/cancel" with body:
      """
      {}
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/1",
        "@type":"Task",
        "id":1,
        "type":"PICKUP",
        "status":"CANCELLED",
        "@*@":"@*@"
      }
      """
    And the database entity "AppBundle\Entity\Sylius\Order" with id "1" should have a property "state" with value "new"

  Scenario: Cancel once task in multi-dropoff order with distance pricing - order stays new and price recalculated
    Given the fixtures files are loaded with purge:
      | setup_default.yml |
    Given the fixtures files are loaded:
      | user_dispatcher.yml                    |
      | store_w_distance_pricing.yml           |
      | package_delivery_order_multi_dropoff.yml |
    And the user "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    And the database entity "AppBundle\Entity\Sylius\Order" with id "1" should have a property "state" with value "new"
    And the database entity "AppBundle\Entity\Sylius\Order" with id "1" should have a property "total" with value "600"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/2/cancel" with body:
      """
      {}
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks/2",
        "@type":"Task",
        "id":2,
        "status":"CANCELLED",
        "@*@":"@*@"
      }
      """
    And the database entity "AppBundle\Entity\Sylius\Order" with id "1" should have a property "state" with value "new"

  Scenario: Cancel once task in multi-dropoff order with manual supplements - order stays accepted, price recalculated and manual supplements kept
    Given the fixtures files are loaded:
      | sylius_taxation.yml |
      | payment_methods.yml |
      | sylius_products.yml |
      | store_with_manual_supplements.yml |
    And the setting "subject_to_vat" has value "1"
    And the user "dispatcher" is loaded:
      | email      | dispatcher@coopcycle.org |
      | password   | 123456            |
    And the user "dispatcher" has role "ROLE_DISPATCHER"
    And the user "dispatcher" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "dispatcher" sends a "POST" request to "/api/deliveries" with body:
      """
      {
        "store":"/api/stores/1",
        "tasks": [
          {
            "type": "pickup",
            "address": "24, Rue de la Paix Paris",
            "doneBefore": "tomorrow 13:00"
          },
          {
            "type": "dropoff",
            "address": "48, Rue de Rivoli Paris",
            "doneBefore": "tomorrow 15:00"
          },
          {
            "type": "dropoff",
            "address": "48, Rue de Rivoli Paris",
            "doneBefore": "tomorrow 16:00",
            "weight": 30000
          }
        ],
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
    And the database entity "AppBundle\Entity\Sylius\Order" should have a property "state" with value "accepted"
    # Base: 499, weight: 250, manual supplement: 200
    And the database entity "AppBundle\Entity\Sylius\Order" should have a property "total" with value "949"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "dispatcher" sends a "PUT" request to "/api/tasks/3/cancel" with body:
    """
    {}
    """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
    """
    {
      "@context":"/api/contexts/Task",
      "@id":"/api/tasks/3",
      "@type":"Task",
      "id":3,
      "status":"CANCELLED",
      "@*@":"@*@"
    }
    """
    And the database entity "AppBundle\Entity\Sylius\Order" should have a property "state" with value "accepted"
    # Base: 499, manual supplement: 200

  Scenario: Cancel multiple tasks at once - orders are cancelled when all their tasks are, others are reported
    Given the fixtures files are loaded:
      | bulk_cancel_tasks.yml |
    And the user "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/cancel" with body:
      """
      {
        "tasks": [
          "/api/tasks/1",
          "/api/tasks/2",
          "/api/tasks/3",
          "/api/tasks/4"
        ]
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "success": [
          {
            "@id":"/api/tasks/1",
            "@type":"Task",
            "id":1,
            "status":"CANCELLED",
            "@*@":"@*@"
          },
          {
            "@id":"/api/tasks/2",
            "@type":"Task",
            "id":2,
            "status":"CANCELLED",
            "@*@":"@*@"
          }
        ],
        "failed": {
          "/api/tasks/3": "@string@.contains('A2')",
          "/api/tasks/4": "@string@.contains('A2')"
        }
      }
      """
    And the database entity "AppBundle\Entity\Sylius\Order" should have a property "state" with value "cancelled"
    And the database entity "AppBundle\Entity\Sylius\Order" should have a property "state" with value "cart"
    And the database entity "AppBundle\Entity\Task" should have a property "status" with value "TODO"

  Scenario: Cancel multiple tasks at once - a task that can't be found doesn't prevent the others to be cancelled
    Given the fixtures files are loaded:
      | bulk_cancel_tasks.yml |
    And the user "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/cancel" with body:
      """
      {
        "tasks": [
          "/api/tasks/1",
          "/api/tasks/2",
          "/api/tasks/999"
        ]
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "success": [
          {
            "@id":"/api/tasks/1",
            "status":"CANCELLED",
            "@*@":"@*@"
          },
          {
            "@id":"/api/tasks/2",
            "status":"CANCELLED",
            "@*@":"@*@"
          }
        ],
        "failed": {
          "/api/tasks/999": "@string@"
        }
      }
      """

  Scenario: Cancel multiple tasks at once requires the dispatcher role
    Given the fixtures files are loaded:
      | bulk_cancel_tasks.yml |
    And the courier "bob" is loaded:
      | email     | bob@coopcycle.org |
      | password  | 123456            |
      | telephone | 0033612345678     |
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/tasks/cancel" with body:
      """
      {
        "tasks": [
          "/api/tasks/1"
        ]
      }
      """
    Then the response status code should be 403

  Scenario: Get delivery form data for a task
      Given the fixtures files are loaded with purge:
        | setup_default.yml |
      Given the fixtures files are loaded:
        | store_basic.yml                      |
        | package_delivery_order_assigned.yml  |
    And the user "jane" has role "ROLE_COURIER"
    And the user "jane" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "jane" sends a "GET" request to "/api/tasks/1/delivery_form_data"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context": "/api/contexts/Delivery",
        "@id": "/api/deliveries/1",
        "@type": "http://schema.org/ParcelDelivery",
        "id": 1,
        "pickup": {"@*@":"@*@"},
        "dropoff": {"@*@":"@*@"},
        "tasks": [
          {
            "@type": "Task",
            "@id":"@string@.startsWith('/api/tasks')",
            "id": "@integer@",
            "createdAt": "@string@.isDateTime()",
            "updatedAt": "@string@.isDateTime()",
            "type": "PICKUP",
            "status": "TODO",
            "address": {
              "@id": "@string@.startsWith('/api/addresses')",
              "@type": "http://schema.org/Place",
              "id": "@integer@",
              "company": null,
              "contactName": "John Doe",
              "complete": false,
              "provider": null,
              "description": "Behind the building",
              "geo": {
                "@type": "GeoCoordinates",
                "latitude": 48.8758311,
                "longitude": 2.3675732
              },
              "addressCountry": null,
              "addressLocality": "Paris",
              "addressRegion": null,
              "postalCode": "75001",
              "postOfficeBoxNumber": null,
              "streetAddress": "23, Avenue Claude Vellefaux, 75010 Paris, France",
              "telephone": "+33112121212",
              "deletedAt": null,
              "firstName": "John",
              "lastName": "Doe",
              "deleted": false,
              "name": "Warehouse"
            },
            "after": "@string@.isDateTime()",
            "before": "@string@.isDateTime()",
            "doneAfter": "@string@.isDateTime()",
            "doneBefore": "@string@.isDateTime()",
            "comments": "1.00 kg",
            "tags": [],
            "weight": null,
            "packages": [],
            "metadata": {
              "delivery_position": 1
            },
            "barcode": {
              "barcode": "@string@",
              "label": {"@*@":"@*@"}
            }
          },
          {
            "@type": "Task",
            "@id":"@string@.startsWith('/api/tasks')",
            "id": "@integer@",
            "createdAt": "@string@.isDateTime()",
            "updatedAt": "@string@.isDateTime()",
            "type": "DROPOFF",
            "status": "TODO",
            "address": {
              "@id": "@string@.startsWith('/api/addresses')",
              "@type": "http://schema.org/Place",
              "id": "@integer@",
              "company": null,
              "contactName": "Jane smith",
              "complete": false,
              "provider": null,
              "description": "Leave at the reception",
              "geo": {
                "@type": "GeoCoordinates",
                "latitude": 48.8638614,
                "longitude": 2.3762269
              },
              "addressCountry": null,
              "addressLocality": "Paris",
              "addressRegion": null,
              "postalCode": "75009",
              "postOfficeBoxNumber": null,
              "streetAddress": "72, Rue Saint-Maur, 75011 Paris, France",
              "telephone": "+33112121414",
              "deletedAt": null,
              "firstName": "Jane",
              "lastName": "smith",
              "deleted": false,
              "name": "Office"
            },
            "after": "@string@.isDateTime()",
            "before": "@string@.isDateTime()",
            "doneAfter": "@string@.isDateTime()",
            "doneBefore": "@string@.isDateTime()",
            "comments": "",
            "tags": [],
            "weight": 1000,
            "packages": [],
            "metadata": {
              "delivery_position": 2
            },
            "barcode": {
              "barcode": "@string@",
              "label": {"@*@":"@*@"}
            }
          }
        ],
        "order": {
          "@type": "Order",
          "@id": "/api/orders/1",
          "id": 1,
          "manualSupplements": [],
          "arbitraryPrice": null,
          "pricingRuleSet": null,
          "isSavedOrder": false
        }
      }
      """

    Scenario: Add tags to task
      Given the fixtures files are loaded:
        | tasks.yml           |
      And the courier "bob" is loaded:
        | email     | bob@coopcycle.org |
        | password  | 123456            |
        | telephone | 0033612345678     |
      And the user "bob" has role "ROLE_DISPATCHER"
      And the user "bob" is authenticated
      When I add "Content-Type" header equal to "application/ld+json"
      And I add "Accept" header equal to "application/ld+json"
      And the user "bob" sends a "PUT" request to "/api/tasks/2" with body:
        """
        {
          "tags": ["important"]
        }
        """
      Then the response status code should be 200
      And the response should be in JSON
      And the JSON should match:
        """
        {
          "@context":"/api/contexts/Task",
          "@id":"/api/tasks/2",
          "@type":"Task",
          "tags": [
            {
              "name": "Important",
              "slug": "important",
              "color": "#FF0000"
            }
          ],
          "@*@": "@*@"
        }
        """
      Given I add "Content-Type" header equal to "application/ld+json"
      And I add "Accept" header equal to "application/ld+json"
      And the user "bob" sends a "PUT" request to "/api/tasks/2" with body:
        """
        {
          "tags": ["fragile"]
        }
        """
      Then the response status code should be 200
      And the response should be in JSON
      And the JSON should match:
        """
        {
          "@context":"/api/contexts/Task",
          "@id":"/api/tasks/2",
          "@type":"Task",
          "tags": [
            {
              "name": "Fragile",
              "slug": "fragile",
              "color": "#FFFFFF"
            }
          ],
          "@*@": "@*@"
        }
        """
      Given I add "Content-Type" header equal to "application/ld+json"
      And I add "Accept" header equal to "application/ld+json"
      And the user "bob" sends a "PUT" request to "/api/tasks/2" with body:
        """
        {
          "tags": ["important", "fragile"]
        }
        """
      Then the response status code should be 200
      And the response should be in JSON
      And the JSON should match:
        """
        {
          "@context":"/api/contexts/Task",
          "@id":"/api/tasks/2",
          "@type":"Task",
          "tags": [
            {
              "name": @string@,
              "slug": "@string@.matchRegex('/(fragile|important)/')",
              "color": @string@
            },
            {
              "name": @string@,
              "slug": "@string@.matchRegex('/(fragile|important)/')",
              "color": @string@
            }
          ],
          "@*@": "@*@"
        }
        """

  Scenario: Retrieve all tasks via OAuth with tasks:all scope
    Given the fixtures files are loaded:
      | tasks.yml |
    And there is an OAuth client named "Acme" with scopes "tasks:all"
    And the OAuth client with name "Acme" has an access token with scope "tasks:all"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "GET" request to "/api/tasks"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Task",
        "@id":"/api/tasks",
        "@type":"hydra:Collection",
        "hydra:totalItems":11,
        "hydra:member":[
          {
            "@id":"@string@.startsWith('/api/tasks')",
            "@type":"Task",
            "@*@":"@*@"
          },
          "@array_previous_repeat@"
        ],
        "@*@":"@*@"
      }
      """

  Scenario: Deny access to task collection via OAuth without tasks:all scope
    Given the fixtures files are loaded:
      | tasks.yml |
    And there is an OAuth client named "Acme" with scopes "tasks"
    And the OAuth client with name "Acme" has an access token with scope "tasks"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the OAuth client "Acme" sends a "GET" request to "/api/tasks"
    Then the response status code should be 403
