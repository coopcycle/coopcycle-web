Feature: Shifts

  Scenario: Dispatcher creates a shift with assignees
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the courier "alice" is loaded:
      | email    | alice@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-06-29T09:00:00",
        "endsAt": "2026-06-29T17:00:00",
        "slots": 2,
        "breakMinutes": 30,
        "comment": "Bring your own bike lock",
        "users": ["/api/users/1", "/api/users/2"]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Shift",
        "@id":"/api/shifts/1",
        "@type":"Shift",
        "id":1,
        "activity":"delivery",
        "startsAt":"@string@.isDateTime()",
        "endsAt":"@string@.isDateTime()",
        "slots":2,
        "breakMinutes":30,
        "comment":"Bring your own bike lock",
        "requiredSkills":[],
        "waitlist":[],
        "assignments":[
          {
            "@id":"@string@",
            "@type":"ShiftAssignment",
            "user":{
              "@id":"/api/users/1",
              "@type":"User",
              "username":"sarah"
            },
            "createdAt":"@string@.isDateTime()",
            "adjustment":"@*@"
          },
          {
            "@id":"@string@",
            "@type":"ShiftAssignment",
            "user":{
              "@id":"/api/users/2",
              "@type":"User",
              "username":"alice"
            },
            "createdAt":"@string@.isDateTime()",
            "adjustment":"@*@"
          }
        ]
      }
      """

  Scenario: Courier can not create or list shifts
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-06-29T09:00:00",
        "endsAt": "2026-06-29T17:00:00"
      }
      """
    Then the response status code should be 403
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/shifts"
    Then the response status code should be 403

  Scenario: Courier retrieves own shifts
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the courier "alice" is loaded:
      | email    | alice@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-06-29T09:00:00",
        "endsAt": "2026-06-29T17:00:00",
        "comment": "Bring your own bike lock",
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "dispatch",
        "startsAt": "2026-06-30T09:00:00",
        "endsAt": "2026-06-30T17:00:00",
        "users": ["/api/users/2"]
      }
      """
    Then the response status code should be 201
    # Shift of a week that stays a draft: it must not be visible to the courier
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-07-06T09:00:00",
        "endsAt": "2026-07-06T17:00:00",
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/publish_week" with body:
      """
      {
        "week": "2026-06-29"
      }
      """
    Then the response status code should be 204
    Given the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/shifts?date[after]=2026-06-29&date[before]=2026-07-12"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Shift",
        "@id":"/api/me/shifts",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@id":"/api/shifts/1",
            "@type":"Shift",
            "id":1,
            "activity":"delivery",
            "startsAt":"@string@.isDateTime()",
            "endsAt":"@string@.isDateTime()",
            "slots":1,
            "breakMinutes":0,
            "comment":"Bring your own bike lock",
            "requiredSkills":[],
        "waitlist":[],
            "assignments":"@array@"
          }
        ],
        "hydra:totalItems":1,
        "hydra:view":"@*@",
        "hydra:search":"@*@"
      }
      """

  Scenario: Dispatcher updates shift assignees
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the courier "alice" is loaded:
      | email    | alice@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-06-29T09:00:00",
        "endsAt": "2026-06-29T17:00:00",
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/shifts/1" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-06-29T09:00:00",
        "endsAt": "2026-06-29T17:00:00",
        "users": ["/api/users/2"]
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Shift",
        "@id":"/api/shifts/1",
        "@type":"Shift",
        "id":1,
        "activity":"delivery",
        "startsAt":"@string@.isDateTime()",
        "endsAt":"@string@.isDateTime()",
        "slots":1,
        "breakMinutes":0,
        "comment":null,
        "requiredSkills":[],
        "waitlist":[],
        "assignments":[
          {
            "@id":"@string@",
            "@type":"ShiftAssignment",
            "user":{
              "@id":"/api/users/2",
              "@type":"User",
              "username":"alice"
            },
            "createdAt":"@string@.isDateTime()",
            "adjustment":"@*@"
          }
        ]
      }
      """

  Scenario: Courier requests a holiday, dispatcher approves it
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/holiday_requests" with body:
      """
      {
        "startDate": "2026-07-06",
        "endDate": "2026-07-10",
        "comment": "Summer break"
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/HolidayRequest",
        "@id":"/api/holiday_requests/1",
        "@type":"HolidayRequest",
        "id":1,
        "user":{
          "@id":"/api/users/1",
          "@type":"User",
          "username":"sarah"
        },
        "startDate":"@string@.isDateTime()",
        "endDate":"@string@.isDateTime()",
        "status":"pending",
        "type":"holiday",
        "comment":"Summer break",
        "actionedBy":null,
        "actionedAt":null,
        "createdAt":"@string@.isDateTime()"
      }
      """
    Given the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/holiday_requests/1/approve" with body:
      """
      {}
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/HolidayRequest",
        "@id":"@string@",
        "@type":"HolidayRequest",
        "id":1,
        "user":{
          "@id":"/api/users/1",
          "@type":"User",
          "username":"sarah"
        },
        "startDate":"@string@.isDateTime()",
        "endDate":"@string@.isDateTime()",
        "status":"approved",
        "type":"holiday",
        "comment":"Summer break",
        "actionedBy":{
          "@id":"/api/users/2",
          "@type":"User",
          "username":"bob"
        },
        "actionedAt":"@string@.isDateTime()",
        "createdAt":"@string@.isDateTime()"
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/holiday_requests/1/approve" with body:
      """
      {}
      """
    Then the response status code should be 400

  Scenario: Courier can not approve own holiday request
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/holiday_requests" with body:
      """
      {
        "startDate": "2026-07-06",
        "endDate": "2026-07-10"
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/holiday_requests/1/approve" with body:
      """
      {}
      """
    Then the response status code should be 403
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/holiday_requests"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/HolidayRequest",
        "@id":"/api/me/holiday_requests",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@id":"/api/holiday_requests/1",
            "@type":"HolidayRequest",
            "id":1,
            "user":"@*@",
            "startDate":"@string@.isDateTime()",
            "endDate":"@string@.isDateTime()",
            "status":"pending",
            "type":"holiday",
            "comment":null,
            "actionedBy":null,
            "actionedAt":null,
            "createdAt":"@string@.isDateTime()"
          }
        ],
        "hydra:totalItems":1,
        "hydra:search":"@*@"
      }
      """

  Scenario: Dispatcher records a sick leave for a courier
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/holiday_requests" with body:
      """
      {
        "type": "sick_leave",
        "user": "/api/users/1",
        "startDate": "2026-07-13",
        "endDate": "2026-07-14",
        "comment": "Flu"
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/HolidayRequest",
        "@id":"/api/holiday_requests/1",
        "@type":"HolidayRequest",
        "id":1,
        "user":{
          "@id":"/api/users/1",
          "@type":"User",
          "username":"sarah"
        },
        "startDate":"@string@.isDateTime()",
        "endDate":"@string@.isDateTime()",
        "status":"approved",
        "type":"sick_leave",
        "comment":"Flu",
        "actionedBy":{
          "@id":"/api/users/2",
          "@type":"User",
          "username":"bob"
        },
        "actionedAt":"@string@.isDateTime()",
        "createdAt":"@string@.isDateTime()"
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/holiday_requests/1/reject" with body:
      """
      {}
      """
    Then the response status code should be 400
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/holiday_requests" with body:
      """
      {
        "type": "sick_leave",
        "startDate": "2026-07-20",
        "endDate": "2026-07-20"
      }
      """
    Then the response status code should be 400
    When the user "bob" sends a "GET" request to "/api/payroll_export?month=2026-07&format=csv"
    Then the response status code should be 200
    And the response should contain "sarah,,0,0,0,0,2"
    Given the user "sarah" is authenticated
    When I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/holiday_requests"
    Then the response status code should be 200
    And the JSON node "hydra:member[0].type" should be equal to "sick_leave"
    And the JSON node "hydra:member[0].status" should be equal to "approved"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "DELETE" request to "/api/holiday_requests/1"
    Then the response status code should be 403

  Scenario: Courier can not record a sick leave
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the courier "alice" is loaded:
      | email    | alice@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/holiday_requests" with body:
      """
      {
        "type": "sick_leave",
        "user": "/api/users/2",
        "startDate": "2026-07-13",
        "endDate": "2026-07-14"
      }
      """
    Then the response status code should be 403

  Scenario: Copying a week skips users on approved holiday
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the courier "alice" is loaded:
      | email    | alice@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-06-23T09:00:00",
        "endsAt": "2026-06-23T17:00:00",
        "slots": 2,
        "users": ["/api/users/1", "/api/users/2"]
      }
      """
    Then the response status code should be 201
    Given the user "alice" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "alice" sends a "POST" request to "/api/holiday_requests" with body:
      """
      {
        "startDate": "2026-06-29",
        "endDate": "2026-07-03"
      }
      """
    Then the response status code should be 201
    Given the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/holiday_requests/1/approve" with body:
      """
      {}
      """
    Then the response status code should be 200
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/copy_week" with body:
      """
      {
        "sourceWeek": "2026-06-22",
        "targetWeek": "2026-06-29"
      }
      """
    Then the response status code should be 204
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/shifts?date[after]=2026-06-29&date[before]=2026-07-05"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Shift",
        "@id":"/api/shifts",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "@id":"/api/shifts/2",
            "@type":"Shift",
            "id":2,
            "activity":"delivery",
            "startsAt":"@string@.isDateTime()",
            "endsAt":"@string@.isDateTime()",
            "slots":2,
            "breakMinutes":0,
            "comment":null,
            "requiredSkills":[],
        "waitlist":[],
            "assignments":[
              {
                "@id":"@string@",
                "@type":"ShiftAssignment",
                "user":{
                  "@id":"/api/users/1",
                  "@type":"User",
                  "username":"sarah"
                },
                "createdAt":"@string@.isDateTime()",
                "adjustment":"@*@"
              }
            ]
          }
        ],
        "hydra:totalItems":1,
        "hydra:view":"@*@",
        "hydra:search":"@*@"
      }
      """

  Scenario: Dispatcher clears all the shifts of a week
    Given the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-06-22T09:00:00",
        "endsAt": "2026-06-22T17:00:00",
        "users": []
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "dispatch",
        "startsAt": "2026-06-25T08:00:00",
        "endsAt": "2026-06-25T13:00:00",
        "users": []
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/clear_week" with body:
      """
      {
        "week": "2026-06-22"
      }
      """
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/ShiftWeekClear",
        "@id":"@string@",
        "@type":"ShiftWeekClear",
        "cleared":2
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/shifts?date[after]=2026-06-22&date[before]=2026-06-28"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Shift",
        "@id":"/api/shifts",
        "@type":"hydra:Collection",
        "hydra:member":[],
        "hydra:totalItems":0,
        "@*@":"@*@"
      }
      """

  Scenario: Clearing a published week is rejected
    Given the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-06-29T09:00:00",
        "endsAt": "2026-06-29T17:00:00",
        "users": []
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/publish_week" with body:
      """
      {
        "week": "2026-06-29"
      }
      """
    Then the response status code should be 204
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/clear_week" with body:
      """
      {
        "week": "2026-06-29"
      }
      """
    Then the response status code should be 400
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/shifts?date[after]=2026-06-29&date[before]=2026-07-05"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Shift",
        "@id":"/api/shifts",
        "@type":"hydra:Collection",
        "hydra:totalItems":1,
        "@*@":"@*@"
      }
      """

  Scenario: Courier can not clear a week
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/shifts/clear_week" with body:
      """
      {
        "week": "2026-06-29"
      }
      """
    Then the response status code should be 403

  Scenario: Assigning a courier to a shift does NOT automatically add them to the dispatch
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-06-29T09:00:00",
        "endsAt": "2026-06-29T17:00:00",
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/task_lists?date=2026-06-29"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskList",
        "@id":"/api/task_lists",
        "@type":"hydra:Collection",
        "hydra:member":[],
        "hydra:totalItems":0,
        "hydra:view":"@*@",
        "hydra:search":"@*@"
      }
      """

  Scenario: Opening the dispatch adds the couriers planned that day
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-06-29T09:00:00",
        "endsAt": "2026-06-29T17:00:00",
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/dispatch_sync" with body:
      """
      { "date": "2026-06-29" }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"@string@",
        "@id":"@string@",
        "@type":"ShiftDispatchSync",
        "added":1,
        "taskLists":[
          {
            "@id":"@string@.startsWith('/api/task_lists/')",
            "@type":"TaskList",
            "username":"sarah",
            "date":"2026-06-29",
            "items":[],
            "@*@":"@*@"
          }
        ]
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/task_lists?date=2026-06-29"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskList",
        "@id":"/api/task_lists",
        "@type":"hydra:Collection",
        "hydra:member":[
          {
            "username":"sarah",
            "date":"2026-06-29",
            "items":[],
            "@*@":"@*@"
          }
        ],
        "hydra:totalItems":1,
        "hydra:view":"@*@",
        "hydra:search":"@*@"
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/dispatch_sync" with body:
      """
      { "date": "2026-06-29" }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"@string@",
        "@id":"@string@",
        "@type":"ShiftDispatchSync",
        "added":0,
        "taskLists":[]
      }
      """

  Scenario: Dispatch sync ignores shifts whose activity is not configured for it
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "administration",
        "startsAt": "2026-06-29T09:00:00",
        "endsAt": "2026-06-29T17:00:00",
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/dispatch_sync" with body:
      """
      { "date": "2026-06-29" }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"@string@",
        "@id":"@string@",
        "@type":"ShiftDispatchSync",
        "added":0,
        "taskLists":[]
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/task_lists?date=2026-06-29"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/TaskList",
        "@id":"/api/task_lists",
        "@type":"hydra:Collection",
        "hydra:member":[],
        "hydra:totalItems":0,
        "hydra:view":"@*@",
        "hydra:search":"@*@"
      }
      """

  Scenario: Courier can not sync the dispatch
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/shifts/dispatch_sync" with body:
      """
      { "date": "2026-06-29" }
      """
    Then the response status code should be 403

  Scenario: Dispatcher reads and updates shift settings
    Given the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/shift_settings"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/ShiftSettings",
        "@id":"/api/shift_settings",
        "@type":"ShiftSettings",
        "throughput":@double@,
        "serviceLevel":@double@,
        "legal":{"template":null,"rules":"@*@"},
        "legalTemplates":"@*@",
        "timeTracking":@boolean@
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/shift_settings" with body:
      """
      {
        "throughput": 3.5
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/ShiftSettings",
        "@id":"/api/shift_settings",
        "@type":"ShiftSettings",
        "throughput":3.5,
        "serviceLevel":@double@,
        "legal":{"template":null,"rules":"@*@"},
        "legalTemplates":"@*@",
        "timeTracking":@boolean@
      }
      """

  Scenario: Courier can read but not change shift settings
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/shift_settings"
    Then the response status code should be 200
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/shift_settings" with body:
      """
      {
        "throughput": 3.5
      }
      """
    Then the response status code should be 403

  Scenario: Dispatcher generates a schedule suggestion from demand
    Given the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/generate_schedule" with body:
      """
      {
        "week": "2026-07-13"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"@string@",
        "@id":"@string@",
        "@type":"ShiftScheduleSuggestion",
        "shifts":@array@,
        "days":@array@,
        "meta":{
          "lookbackWeeks":@integer@,
          "serviceLevel":@double@,
          "throughput":@double@,
          "observations":@integer@,
          "forecaster":@string@
        }
      }
      """

  Scenario: Courier can not generate a schedule
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/shifts/generate_schedule" with body:
      """
      { "week": "2026-07-13" }
      """
    Then the response status code should be 403

  Scenario: Dispatcher batch-creates shifts
    Given the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/batch" with body:
      """
      {
        "shifts": [
          { "activity": "delivery", "startsAt": "2026-07-13T12:00:00", "endsAt": "2026-07-13T15:00:00", "slots": 2 },
          { "activity": "delivery", "startsAt": "2026-07-13T19:00:00", "endsAt": "2026-07-13T22:00:00", "slots": 1 }
        ]
      }
      """
    Then the response status code should be 201
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"@string@",
        "@id":"@string@",
        "@type":"ShiftBatch",
        "created":2
      }
      """

  Scenario: Dispatcher views the shifts dashboard fill rate by week
    Given the current time is "2026-06-29 10:00:00"
    And the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the courier "alice" is loaded:
      | email    | alice@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-06-29T09:00:00",
        "endsAt": "2026-06-29T17:00:00",
        "slots": 2,
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-07-06T09:00:00",
        "endsAt": "2026-07-06T17:00:00",
        "slots": 4,
        "users": ["/api/users/1", "/api/users/2"]
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/shifts/dashboard?weeks=3"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"@string@",
        "@id":"@string@",
        "@type":"ShiftDashboard",
        "weeks":[
          {
            "weekStart":"2026-06-29",
            "weekEnd":"2026-07-05",
            "totalSlots":2,
            "totalAssignments":1,
            "fillRate":0.5,
            "published":false
          },
          {
            "weekStart":"2026-07-06",
            "weekEnd":"2026-07-12",
            "totalSlots":4,
            "totalAssignments":2,
            "fillRate":0.5,
            "published":false
          },
          {
            "weekStart":"2026-07-13",
            "weekEnd":"2026-07-19",
            "totalSlots":0,
            "totalAssignments":0,
            "fillRate":0,
            "published":false
          }
        ]
      }
      """

  Scenario: Dispatcher navigates the shifts dashboard to an arbitrary week
    Given the current time is "2026-06-29 10:00:00"
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/shifts/dashboard?weeks=2&from=2026-01-14"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"@string@",
        "@id":"@string@",
        "@type":"ShiftDashboard",
        "weeks":[
          {
            "weekStart":"2026-01-12",
            "weekEnd":"2026-01-18",
            "totalSlots":0,
            "totalAssignments":0,
            "fillRate":0,
            "published":false
          },
          {
            "weekStart":"2026-01-19",
            "weekEnd":"2026-01-25",
            "totalSlots":0,
            "totalAssignments":0,
            "fillRate":0,
            "published":false
          }
        ]
      }
      """

  Scenario: Courier can not view the shifts dashboard
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/shifts/dashboard"
    Then the response status code should be 403

  Scenario: Courier subscribes to their shift calendar feed
    Given the current time is "2026-07-01 08:00:00"
    And the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-07-13T09:00:00",
        "endsAt": "2026-07-13T17:00:00",
        "slots": 1,
        "breakMinutes": 30,
        "comment": "Bring your bike; and a lock",
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    # Shift of a week that stays a draft: it must not be in the feed
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-07-20T09:00:00",
        "endsAt": "2026-07-20T17:00:00",
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/publish_week" with body:
      """
      {
        "week": "2026-07-13"
      }
      """
    Then the response status code should be 204
    Given the user "sarah" is authenticated
    When I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/shift_calendar"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"@string@",
        "@id":"@string@",
        "@type":"ShiftCalendar",
        "feedUrl":"@string@.contains('/calendar/shifts/')"
      }
      """
    When the user "sarah" requests their shift calendar feed
    Then the response status code should be 200
    And the response should contain "BEGIN:VCALENDAR"
    And the response should contain "BEGIN:VEVENT"
    And the response should contain "DTSTART:20260713T"
    And the response should contain "Bring your bike\; and a lock"
    And the response should not contain "DTSTART:20260720T"
    When the user "sarah" requests their shift calendar feed with an invalid token
    Then the response status code should be 404

  Scenario: Dispatcher configures legal constraints and sees violations
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/shift_settings" with body:
      """
      {
        "legal": {
          "template": "ccn_transport_fr",
          "rules": { "maxDailyHours": 11 }
        }
      }
      """
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/ShiftSettings",
        "@id":"/api/shift_settings",
        "@type":"ShiftSettings",
        "throughput":@double@,
        "serviceLevel":@double@,
        "legal":{
          "template":"ccn_transport_fr",
          "rules":{"maxDailyHours":11}
        },
        "legalTemplates":"@*@",
        "timeTracking":@boolean@
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-07-20T06:00:00",
        "endsAt": "2026-07-20T19:00:00",
        "breakMinutes": 30,
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    When I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/shifts/compliance?week=2026-07-22"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"@string@",
        "@id":"@string@",
        "@type":"ShiftCompliance",
        "week":"2026-07-20",
        "template":"ccn_transport_fr",
        "violations":[
          {
            "username":"sarah",
            "rule":"maxDailyHours",
            "date":"2026-07-20",
            "actual":12.5,
            "limit":11
          }
        ]
      }
      """

  Scenario: Compliance check is empty when no template is configured
    Given the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/shifts/compliance?week=2026-07-22"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"@string@",
        "@id":"@string@",
        "@type":"ShiftCompliance",
        "week":"2026-07-20",
        "template":null,
        "violations":[]
      }
      """

  Scenario: Courier can not read the compliance check
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/shifts/compliance?week=2026-07-22"
    Then the response status code should be 403

  Scenario: Employee reports actual worked time, dispatcher adjusts it, employee reverts it
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the courier "alice" is loaded:
      | email    | alice@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-07-13T09:00:00",
        "endsAt": "2026-07-13T17:00:00",
        "breakMinutes": 30,
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    Given the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/shifts/1/report_time" with body:
      """
      {
        "startsAt": "2026-07-13T09:00:00",
        "endsAt": "2026-07-13T18:30:00",
        "breakMinutes": 30,
        "comment": "Big delivery batch, stayed late"
      }
      """
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/Shift",
        "@id":"@string@",
        "@type":"Shift",
        "id":1,
        "activity":"delivery",
        "startsAt":"@string@.isDateTime()",
        "endsAt":"@string@.isDateTime()",
        "slots":1,
        "breakMinutes":30,
        "comment":null,
        "requiredSkills":[],
        "waitlist":[],
        "assignments":[
          {
            "@id":"@string@",
            "@type":"ShiftAssignment",
            "user":{
              "@id":"/api/users/1",
              "@type":"User",
              "username":"sarah"
            },
            "createdAt":"@string@.isDateTime()",
            "adjustment":{
              "@id":"@string@",
              "@type":"ShiftTimeAdjustment",
              "startsAt":"@string@.contains('2026-07-13T09:00:00')",
              "endsAt":"@string@.contains('2026-07-13T18:30:00')",
              "breakMinutes":30,
              "comment":"Big delivery batch, stayed late",
              "reportedBy":{
                "@id":"/api/users/1",
                "@type":"User",
                "username":"sarah"
              },
              "source":"report",
              "validatedAt":null,
              "validatedBy":null,
              "updatedAt":"@string@.isDateTime()"
            }
          }
        ]
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/shifts/1/report_time" with body:
      """
      {
        "user": "/api/users/1",
        "startsAt": "2026-07-13T09:00:00",
        "endsAt": "2026-07-13T18:00:00",
        "breakMinutes": 45
      }
      """
    Then the response status code should be 200
    And the response should contain "18:00:00"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/shifts/1/report_time" with body:
      """
      { "clear": true }
      """
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"@string@",
        "@id":"@string@",
        "@type":"Shift",
        "id":1,
        "activity":"delivery",
        "startsAt":"@string@.isDateTime()",
        "endsAt":"@string@.isDateTime()",
        "slots":1,
        "breakMinutes":30,
        "comment":null,
        "requiredSkills":[],
        "waitlist":[],
        "assignments":[
          {
            "@id":"@string@",
            "@type":"ShiftAssignment",
            "user":"@*@",
            "createdAt":"@string@.isDateTime()",
            "adjustment":null
          }
        ]
      }
      """

  Scenario: Employee can not report time for someone else or on a shift they are not assigned to
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the courier "alice" is loaded:
      | email    | alice@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-07-13T09:00:00",
        "endsAt": "2026-07-13T17:00:00",
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    Given the user "alice" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "alice" sends a "PUT" request to "/api/shifts/1/report_time" with body:
      """
      {
        "user": "/api/users/1",
        "startsAt": "2026-07-13T09:00:00",
        "endsAt": "2026-07-13T18:00:00"
      }
      """
    Then the response status code should be 403
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "alice" sends a "PUT" request to "/api/shifts/1/report_time" with body:
      """
      {
        "startsAt": "2026-07-13T09:00:00",
        "endsAt": "2026-07-13T18:00:00"
      }
      """
    Then the response status code should be 400

  Scenario: Dispatcher exports monthly payroll variables
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "bob" is loaded:
      | email    | bob@coopcycle.org |
      | password | 123456            |
    And the user "bob" has role "ROLE_DISPATCHER"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-07-13T09:00:00",
        "endsAt": "2026-07-13T17:00:00",
        "breakMinutes": 30,
        "users": ["/api/users/1"]
      }
      """
    Then the response status code should be 201
    Given the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/shifts/1/report_time" with body:
      """
      {
        "startsAt": "2026-07-13T09:00:00",
        "endsAt": "2026-07-13T19:00:00",
        "breakMinutes": 30
      }
      """
    Then the response status code should be 200
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/holiday_requests" with body:
      """
      {
        "startDate": "2026-07-30",
        "endDate": "2026-08-03",
        "comment": "Long weekend"
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/holiday_requests/1/approve" with body:
      """
      {}
      """
    Then the response status code should be 200
    When the user "bob" sends a "GET" request to "/api/payroll_export?month=2026-07&format=csv"
    Then the response status code should be 200
    And the response should contain "sarah,,7.5,9.5,2,2,0"
    When the user "bob" sends a "GET" request to "/api/payroll_export?month=2026-07&format=xlsx"
    Then the response status code should be 200
    When the user "bob" sends a "GET" request to "/api/payroll_export?month=2026-07&format=doc"
    Then the response status code should be 400

  Scenario: Courier can not export payroll variables
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When the user "sarah" sends a "GET" request to "/api/payroll_export?month=2026-07&format=csv"
    Then the response status code should be 403

  Scenario: Courier filters own holiday requests by week
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/holiday_requests" with body:
      """
      {
        "startDate": "2026-06-30",
        "endDate": "2026-07-02"
      }
      """
    Then the response status code should be 201
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/holiday_requests" with body:
      """
      {
        "startDate": "2026-07-20",
        "endDate": "2026-07-24"
      }
      """
    Then the response status code should be 201
    # No date filter: the whole history, as every app released before the week
    # picker expects.
    When I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/holiday_requests"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON node "hydra:totalItems" should be equal to 2
    # Week of 2026-06-29: only the first request
    When I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/holiday_requests?date[after]=2026-06-29&date[before]=2026-07-05"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON node "hydra:totalItems" should be equal to 1
    And the JSON node "hydra:member[0].startDate" should match "/^2026-06-30/"
    # Week of 2026-07-20: only the second request
    When I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/holiday_requests?date[after]=2026-07-20&date[before]=2026-07-26"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON node "hydra:totalItems" should be equal to 1
    And the JSON node "hydra:member[0].startDate" should match "/^2026-07-20/"
    # A week in between: neither
    When I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/holiday_requests?date[after]=2026-07-06&date[before]=2026-07-12"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON node "hydra:totalItems" should be equal to 0
    # Overlap: a week covering only the tail of the second request still matches
    When I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/holiday_requests?date[after]=2026-07-24&date[before]=2026-07-30"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON node "hydra:totalItems" should be equal to 1
