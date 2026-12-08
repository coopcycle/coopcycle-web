Feature: Settings

  Scenario: Retrieve settings with custom theme
    Given the setting "theme" has value:
      """
      {"primary":"oklch(0.45 0.20 210)","primary-content":"oklch(0.95 0.03 210)"}
      """
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And I send a "GET" request to "/api/settings"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON node "theme.primary" should be equal to "oklch(0.45 0.20 210)"
    And the JSON node "theme.primary-content" should be equal to "oklch(0.95 0.03 210)"

  Scenario: Retrieve settings
    Given the setting "latlng" has value "48.856613,2.352222"
    And the setting "brand_name" has value "CoopCycle"
    And the setting "stripe_test_publishable_key" has value "pk_1234567890"
    And the setting "mercadopago_test_publishable_key" has value "TEST_123456"
    And the setting "mercadopago_access_token" has value "TEST_123456"
    And the setting "currency_code" has value "eur"
    And the setting "phone_number" has value "+33612345678"
    And the setting "administrator_email" has value "dev@coopcycle.org"
    And the setting "guest_checkout_enabled" has value "true"
    When I add "Content-Type" header equal to "application/ld+json"
    And I add "Accept" header equal to "application/ld+json"
    And I send a "GET" request to "/api/settings"
    Then the response status code should be 200
    And the response should be in JSON
    And the JSON should match:
      """
      {
        "brand_name":"CoopCycle",
        "country":"fr",
        "locale":"fr",
        "stripe_publishable_key":"pk_1234567890",
        "payment_gateway":"stripe",
        "mercadopago_publishable_key":"TEST_123456",
        "latlng":"48.856613,2.352222",
        "currency_code":"eur",
        "phone_number":"+33612345678",
        "administrator_email":"dev@coopcycle.org",
        "guest_checkout_enabled":@boolean@,
        "split_terms_and_conditions_and_privacy_policy":@boolean@,
        "shift_planning_enabled":@boolean@,
        "shift_time_tracking_enabled":@boolean@,
        "average_preparation_time": @number@,
        "average_shipping_time": @number@,
        "motto": "@string@||@null@",
        "order_confirm_message": @string@,
        "edenred_client_id": "@string@",
        "edenred_authorization_endpoint": "@string@",
        "paygreen_public_key": "@null@",
        "theme": @array@,
        "timezone": "@string@"
      }
      """
