context('Setup simple km-based pricing (role: admin, classic form)', () => {
  beforeEach(() => {
    cy.loadFixturesWithSetup('user_admin.yml')
    cy.login('admin', '12345678')
  })

  it('creates simple km-based pricing rule', function () {
    cy.visit('/admin/deliveries/pricing/new?ui=legacy')
    cy.get('#pricing_rule_set_name').type('Old school')

    // Select strategy: All the matching rules
    // Not `.required`: since symfony/twig-bridge 6.4.51 the bootstrap themes pass
    // label_required: false to every child of an expanded choice, so the
    // individual radio labels no longer carry that class.
    cy.get('#pricing_rule_set_strategy > :nth-child(2) > label').click()
    cy.get('#pricing_rule_set_strategy_1').check()

    // Rule: distance > 0; price = 5
    cy.get('[data-testid="pricing_rule_set_add_rule_target_delivery"]').click()
    cy.get('[data-testid="pricing-rule-0"]')
      .within(()=> {
        cy.get('[data-testid="rule-picker-add-condition"]').click()
        cy.get('tr > :nth-child(1) > .form-control').select('distance')
        cy.get('[width="20%"] > .form-control').select('>')
        cy.get('#pricing_rule_set_rules_0_price').type('5')
      })

    // Rule: distance > 3; price = 3 per 2km above 1km
    cy.get('[data-testid="pricing_rule_set_add_rule_target_delivery"]').click()
    cy.get('[data-testid="pricing-rule-1"]')
      .within(()=> {
        cy.get('[data-testid="rule-picker-add-condition"]').click()
        cy.get('tr > :nth-child(1) > .form-control').select('distance')
        cy.get('[width="20%"] > .form-control').select('>')
        cy.get('[width="25%"] > .form-control').type('3')

        cy.get('[data-testid="pricing_rule_price_type_choice"]',).select('range')
        cy.get('.mr-2 > .form-control').type('3')
        cy.get('[data-testid="price_rule_price_range_editor"] > :nth-child(2) > input.form-control',).type('2')
        cy.get('[data-testid="price_rule_price_range_editor"] > :nth-child(3) > .form-control',).type('1')

      })

    // Save button
    cy.intercept('/admin/deliveries/pricing/*').as('submit')
    cy.get('.btn-block').click()
    cy.wait('@submit', { timeout: 10000 })

    // Pricing rule page
    cy.urlmatch(/\/admin\/deliveries\/pricing\/[0-9]+\?ui=legacy$/, 'match', 'href')

    cy.get('.alert-success', { timeout: 10000 })
      .should('contain', 'Changements sauvegardés')
  })
})
