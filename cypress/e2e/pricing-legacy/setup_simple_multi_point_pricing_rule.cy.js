context('Setup simple multi-point pricing (role: admin, classic form)', () => {
  beforeEach(() => {
    cy.loadFixturesWithSetup(['user_admin.yml', 'packages.yml'])
    cy.login('admin', '12345678')
  })

  it('creates simple multi-point pricing rule', function () {
    cy.visit('/admin/deliveries/pricing/new?ui=legacy')
    cy.get('#pricing_rule_set_name').type('Multi-point pricing')

    // Select strategy: All the matching rules
    // Not `.required`: since symfony/twig-bridge 6.4.51 the bootstrap themes pass
    // label_required: false to every child of an expanded choice, so the
    // individual radio labels no longer carry that class.
    cy.get('#pricing_rule_set_strategy > :nth-child(2) > label').click()
    cy.get('#pricing_rule_set_strategy_1').check()

    // Rule; 7.20 for each dropoff
    cy.get('[data-testid="pricing_rule_set_add_rule_target_task"]').click();
    cy.get('[data-testid="pricing-rule-0"]')
      .within(()=> {
        cy.get('[data-testid="rule-picker-add-condition"]').click();
        cy.get('[data-testid="condition-0"] > :nth-child(1) > .form-control').select('task.type');
        cy.get('[width="25%"] > .form-control').select('DROPOFF');
        cy.get('#pricing_rule_set_rules_0_price').type('7.20');
      })

    // Rule: 1.50 for each dropoff with a package of type XL
    cy.get('[data-testid="pricing_rule_set_add_rule_target_task"]').click();
    cy.get('[data-testid="pricing-rule-1"]')
      .within(()=> {
        cy.get('.rule-picker  > .text-right > [data-testid="rule-picker-add-condition"]').click();
        cy.get('.rule-picker  > .table > tbody > [data-testid="condition-0"] > :nth-child(1) > .form-control').select('task.type');
        cy.get('.rule-picker  > .table > tbody > [data-testid="condition-0"] > [width="25%"] > .form-control').select('DROPOFF');
        cy.get('.rule-picker  > div.text-right > [data-testid="rule-picker-add-condition"]').click();
        cy.get('[data-testid="condition-1"] > :nth-child(1) > .form-control').select('packages');
        cy.get('[data-testid="condition-1"] > [width="25%"] > .form-control').select('XL');
        cy.get('#pricing_rule_set_rules_1_price').type('1.50');
      })

    // Save button
    cy.intercept('POST', '/admin/deliveries/pricing/new*').as('submit')
    cy.get('.btn-block').click()
    cy.wait('@submit', { timeout: 10000 })

    // Pricing rule page
    cy.urlmatch(/\/admin\/deliveries\/pricing\/[0-9]+\?ui=legacy$/, 'match', 'href')

    cy.get('.alert-success', { timeout: 10000 })
      .should('contain', 'Changements sauvegardés')
  })
})
