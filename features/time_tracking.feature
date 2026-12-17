Feature: Time tracking

  Scenario: Courier can not go on duty when time tracking is disabled
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/duty"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/DutyStatus",
        "@id":"/api/me/duty",
        "@type":"DutyStatus",
        "enabled":false,
        "onDuty":false,
        "since":null,
        "currentShift":null
      }
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/me/duty" with body:
      """
      { "onDuty": true }
      """
    Then the response status code should be 400

  Scenario: Courier goes on and off duty, dispatcher validates the clock times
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
    And the current time is "2026-07-13 08:00:00"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "PUT" request to "/api/shift_settings" with body:
      """
      { "timeTracking": true }
      """
    Then the response status code should be 200
    And the JSON node "timeTracking" should be true
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts" with body:
      """
      {
        "activity": "delivery",
        "startsAt": "2026-07-13T09:00:00",
        "endsAt": "2026-07-13T17:00:00",
        "breakMinutes": 30,
        "users": ["/api/users/1", "/api/users/2"]
      }
      """
    Then the response status code should be 201
    Given the current time is "2026-07-13 08:52:00"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/me/duty" with body:
      """
      { "onDuty": true }
      """
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/DutyStatus",
        "@id":"/api/me/duty",
        "@type":"DutyStatus",
        "enabled":true,
        "onDuty":true,
        "since":"@string@.startsWith('2026-07-13T08:52:00')",
        "currentShift":{
          "shift":"/api/shifts/1",
          "activity":"delivery",
          "startsAt":"@string@.startsWith('2026-07-13T09:00:00')",
          "endsAt":"@string@.startsWith('2026-07-13T17:00:00')"
        }
      }
      """
    # Idempotent
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/me/duty" with body:
      """
      { "onDuty": true }
      """
    Then the response status code should be 200
    And the JSON node "since" should contain "2026-07-13T08:52:00"
    Given the current time is "2026-07-13 12:00:00"
    And the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/shifts/time_tracking?week=2026-07-13"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/ShiftTimeTracking",
        "@id":"@string@",
        "@type":"ShiftTimeTracking",
        "week":"2026-07-13",
        "enabled":true,
        "entries":[
          {
            "assignment":@integer@,
            "shift":"/api/shifts/1",
            "activity":"delivery",
            "username":"alice",
            "fullName":"@*@",
            "plannedStartsAt":"@string@.startsWith('2026-07-13T09:00:00')",
            "plannedEndsAt":"@string@.startsWith('2026-07-13T17:00:00')",
            "plannedBreakMinutes":30,
            "plannedMinutes":450,
            "clockIn":null,
            "clockOut":null,
            "startDeltaMinutes":null,
            "endDeltaMinutes":null,
            "workedMinutes":0,
            "gapMinutes":0,
            "sessions":[],
            "status":"missing",
            "adjustment":null
          },
          {
            "assignment":@integer@,
            "shift":"/api/shifts/1",
            "activity":"delivery",
            "username":"sarah",
            "fullName":"@*@",
            "plannedStartsAt":"@string@",
            "plannedEndsAt":"@string@",
            "plannedBreakMinutes":30,
            "plannedMinutes":450,
            "clockIn":"@string@.startsWith('2026-07-13T08:52:00')",
            "clockOut":null,
            "startDeltaMinutes":-8,
            "endDeltaMinutes":null,
            "workedMinutes":188,
            "gapMinutes":0,
            "sessions":[
              {"startedAt":"@string@","endedAt":null}
            ],
            "status":"open",
            "adjustment":null
          }
        ]
      }
      """
    Given the current time is "2026-07-13 17:20:00"
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/me/duty" with body:
      """
      { "onDuty": false }
      """
    Then the response status code should be 200
    And the JSON node "onDuty" should be false
    # The courier's own clock-ins; the week isn't published, so no shift link
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/time_tracking?week=2026-07-13"
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/ShiftTimeTracking",
        "@id":"@string@",
        "@type":"ShiftTimeTracking",
        "week":"2026-07-13",
        "enabled":true,
        "entries":[],
        "sessions":[
          {
            "startedAt":"@string@.startsWith('2026-07-13T08:52:00')",
            "endedAt":"@string@.startsWith('2026-07-13T17:20:00')",
            "workedMinutes":508,
            "shift":null,
            "activity":null
          }
        ]
      }
      """
    Given the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/publish_week" with body:
      """
      { "week": "2026-07-13" }
      """
    Then the response status code should be 204
    Given the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/me/time_tracking?week=2026-07-13"
    Then the response status code should be 200
    And the JSON node "entries[0].shift" should be equal to "/api/shifts/1"
    And the JSON node "sessions[0].shift" should be equal to "/api/shifts/1"
    And the JSON node "sessions[0].activity" should be equal to "delivery"
    Given the user "bob" is authenticated
    # Alice never clocked in: nothing to validate without explicit times
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/time_tracking/validate" with body:
      """
      { "entries": [{ "assignment": 2 }] }
      """
    Then the response status code should be 400
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/time_tracking/validate" with body:
      """
      { "entries": [{ "assignment": 1 }] }
      """
    Then the response status code should be 200
    And the JSON should match:
      """
      {
        "@context":"/api/contexts/ShiftTimeTracking",
        "@id":"@string@",
        "@type":"ShiftTimeTracking",
        "week":null,
        "enabled":true,
        "entries":[
          {
            "assignment":1,
            "shift":"/api/shifts/1",
            "activity":"delivery",
            "username":"sarah",
            "fullName":"@*@",
            "plannedStartsAt":"@string@",
            "plannedEndsAt":"@string@",
            "plannedBreakMinutes":30,
            "plannedMinutes":450,
            "clockIn":"@string@.startsWith('2026-07-13T08:52:00')",
            "clockOut":"@string@.startsWith('2026-07-13T17:20:00')",
            "startDeltaMinutes":-8,
            "endDeltaMinutes":20,
            "workedMinutes":508,
            "gapMinutes":0,
            "sessions":"@array@",
            "status":"validated",
            "adjustment":{
              "startsAt":"@string@.startsWith('2026-07-13T08:52:00')",
              "endsAt":"@string@.startsWith('2026-07-13T17:20:00')",
              "breakMinutes":30,
              "comment":null,
              "source":"duty",
              "validatedAt":"@string@.isDateTime()",
              "validatedBy":"bob"
            }
          }
        ]
      }
      """
    # Dispatcher corrects & validates alice's line (forgot to clock in)
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "POST" request to "/api/shifts/time_tracking/validate" with body:
      """
      {
        "entries": [{
          "assignment": 2,
          "startsAt": "2026-07-13T09:15:00",
          "endsAt": "2026-07-13T17:00:00",
          "breakMinutes": 30,
          "comment": "Forgot to go on duty"
        }]
      }
      """
    Then the response status code should be 200
    And the JSON node "entries[0].status" should be equal to "validated"
    And the JSON node "entries[0].adjustment.source" should be equal to "report"
    # A courier changing validated hours needs a new validation
    Given the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "PUT" request to "/api/shifts/1/report_time" with body:
      """
      {
        "startsAt": "2026-07-13T08:52:00",
        "endsAt": "2026-07-13T18:00:00",
        "breakMinutes": 30
      }
      """
    Then the response status code should be 200
    Given the user "bob" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "bob" sends a "GET" request to "/api/shifts/time_tracking?week=2026-07-13"
    Then the response status code should be 200
    And the JSON node "entries[0].status" should be equal to "validated"
    And the JSON node "entries[1].status" should be equal to "pending"
    And the JSON node "entries[1].adjustment.validatedAt" should be null

  Scenario: Courier can not use the dispatcher time tracking endpoints
    Given the courier "sarah" is loaded:
      | email    | sarah@coopcycle.org |
      | password | 123456              |
    And the user "sarah" is authenticated
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "GET" request to "/api/shifts/time_tracking?week=2026-07-13"
    Then the response status code should be 403
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And the user "sarah" sends a "POST" request to "/api/shifts/time_tracking/validate" with body:
      """
      { "entries": [{ "assignment": 1 }] }
      """
    Then the response status code should be 403
