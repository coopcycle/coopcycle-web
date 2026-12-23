import { START_TASKS_MULTI, COMPLETE_TASKS_MULTI, ADD_TO_GROUP, ASSIGN_MULTI, ASSIGN_WITH_LINKED_TASKS_MULTI, CANCEL_MULTI, CREATE_DELIVERY, CREATE_GROUP, CREATE_TOUR, MOVE_TO_BOTTOM, MOVE_TO_ANOTHER_DAY_MULTI, MOVE_TO_TOP, REMOVE_FROM_GROUP, SEND_TO_WAREHOUSE, SEND_TO_SUBCONTRACTOR, GIVE_BACK_TO_CONTRACTOR, RETRY_FAILED_DELIVERY, UNASSIGN_MULTI, UNASSIGN_SINGLE, RESCHEDULE, REPORT_INCIDENT, TAG_MULTI, getAvailableActionsForTasks } from '../../components/context-menus/TasksContextMenu'


describe('updateTask', () => {
    it('should return actions for a single unassigned task', () => {

        const selectedTasks = [{'@id': '/api/tasks/730', assignedTo: '', previous: null, next: null, packages: [], tour: null}]
        const unassignedTasks = [{'@id': '/api/tasks/730', assignedTo: '', previous: null, next: null, packages: [], tour: null}]
        const linkedTasksIds = []

        const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds)

        expect(actions).toStrictEqual([ASSIGN_MULTI, ASSIGN_WITH_LINKED_TASKS_MULTI, CREATE_GROUP, CREATE_TOUR, CANCEL_MULTI, START_TASKS_MULTI, COMPLETE_TASKS_MULTI, RESCHEDULE, REPORT_INCIDENT, MOVE_TO_ANOTHER_DAY_MULTI, ADD_TO_GROUP])
    })

    it('should return actions for one unassigned pickup and one unassigned dropoff into a group', () => {
        const selectedTasks = [
            {'@id': '/api/tasks/730', type: 'PICKUP', assignedTo: '', previous: null, next: null, packages: [], tour: null, group: {'@id': '/api/task_groups/22' }},
            {'@id': '/api/tasks/731', type: 'DROPOFF', assignedTo: '', previous: null, next: null, packages: [], tour: null, group: {'@id': '/api/task_groups/22' }}
        ]
        const unassignedTasks = [
            {'@id': '/api/tasks/730', type: 'PICKUP', assignedTo: '', previous: null, next: null, packages: [], tour: null, group: {'@id': '/api/task_groups/22' }},
            {'@id': '/api/tasks/731', type: 'DROPOFF', assignedTo: '', previous: null, next: null, packages: [], tour: null, group: {'@id': '/api/task_groups/22' }}]
        const linkedTasksIds = []

        const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds)

        expect(actions).toStrictEqual([START_TASKS_MULTI, COMPLETE_TASKS_MULTI, ASSIGN_MULTI, ASSIGN_WITH_LINKED_TASKS_MULTI, CANCEL_MULTI, CREATE_GROUP, CREATE_TOUR, TAG_MULTI, REMOVE_FROM_GROUP, CREATE_DELIVERY, SEND_TO_WAREHOUSE, MOVE_TO_ANOTHER_DAY_MULTI])

    })

    it('should allow sending a single linked task to a warehouse', () => {

        const selectedTasks = [{'@id': '/api/tasks/730', type: 'DROPOFF', assignedTo: '', previous: '/api/tasks/729', next: null, packages: [], tour: null}]
        const unassignedTasks = [{'@id': '/api/tasks/730', type: 'DROPOFF', assignedTo: '', previous: '/api/tasks/729', next: null, packages: [], tour: null}]
        const linkedTasksIds = ['/api/tasks/729', '/api/tasks/730']

        const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds)

        expect(actions).toContain(SEND_TO_WAREHOUSE)
    })

    it('should allow sending the dropoffs of several deliveries to a warehouse', () => {

        const selectedTasks = [
            {'@id': '/api/tasks/730', type: 'DROPOFF', assignedTo: '', previous: '/api/tasks/729', next: null, packages: [], tour: null},
            {'@id': '/api/tasks/732', type: 'DROPOFF', assignedTo: '', previous: '/api/tasks/731', next: null, packages: [], tour: null},
        ]
        const unassignedTasks = selectedTasks
        const linkedTasksIds = ['/api/tasks/729', '/api/tasks/730', '/api/tasks/731', '/api/tasks/732']

        const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds)

        expect(actions).toContain(SEND_TO_WAREHOUSE)
    })

    it('should not offer warehouse relay when one of several selected tasks is unlinked', () => {

        const selectedTasks = [
            {'@id': '/api/tasks/730', type: 'DROPOFF', assignedTo: '', previous: '/api/tasks/729', next: null, packages: [], tour: null},
            {'@id': '/api/tasks/732', type: 'DROPOFF', assignedTo: '', previous: null, next: null, packages: [], tour: null},
        ]
        const unassignedTasks = selectedTasks
        const linkedTasksIds = ['/api/tasks/729', '/api/tasks/730']

        const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds)

        expect(actions).not.toContain(SEND_TO_WAREHOUSE)
    })

    it('should not offer warehouse relay for a single unlinked task', () => {

        const selectedTasks = [{'@id': '/api/tasks/730', type: 'DROPOFF', assignedTo: '', previous: null, next: null, packages: [], tour: null}]
        const unassignedTasks = [{'@id': '/api/tasks/730', type: 'DROPOFF', assignedTo: '', previous: null, next: null, packages: [], tour: null}]
        const linkedTasksIds = []

        const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds)

        expect(actions).not.toContain(SEND_TO_WAREHOUSE)
    })

    it('should return actions for a single assigned task', () => {

        const selectedTasks = [{'@id': '/api/tasks/730', assignedTo: 'admin', isAssigned: true, previous: null, next: null, packages: [], tour: null}]
        const unassignedTasks = []
        const linkedTasksIds = []

        const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds)

        expect(actions).toStrictEqual([UNASSIGN_SINGLE, MOVE_TO_TOP, MOVE_TO_BOTTOM, CANCEL_MULTI, START_TASKS_MULTI, COMPLETE_TASKS_MULTI, RESCHEDULE, REPORT_INCIDENT])
    })

    it('should return actions for several assigned tasks', () => {

        const selectedTasks = [
            {'@id': '/api/tasks/730', assignedTo: 'admin', isAssigned: true, previous: null, next: null, packages: [], tour: null},
            {'@id': '/api/tasks/731', assignedTo: 'admin', isAssigned: true, previous: null, next: null, packages: [], tour: null},
        ]
        const unassignedTasks = []
        const linkedTasksIds = []

        const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds)

        expect(actions).toStrictEqual([START_TASKS_MULTI, COMPLETE_TASKS_MULTI, UNASSIGN_MULTI])
    })

    it('should return actions for a task into an unassigned tour', () => {
        const selectedTasks = [{'@id': '/api/tasks/730', assignedTo: '', previous: null, next: null, packages: [], tour: {'@id': '/api/tours/111'}}]
        const unassignedTasks = [{'@id': '/api/tasks/730', assignedTo: '', previous: null, next: null, packages: [], tour: {'@id': '/api/tours/111'}}]
        const linkedTasksIds = []

        const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds, true)

        expect(actions).toStrictEqual([])
    })

    it('should return actions for several tasks into an unassigned tour', () => {
        const selectedTasks = [
            {'@id': '/api/tasks/730', assignedTo: '', previous: null, next: null, packages: [], tour: {'@id': '/api/tours/111'}},
            {'@id': '/api/tasks/731', assignedTo: '', previous: null, next: null, packages: [], tour: {'@id': '/api/tours/111'}}
        ]
        const unassignedTasks = [
            {'@id': '/api/tasks/730', assignedTo: '', previous: null, next: null, packages: [], tour: {'@id': '/api/tours/111'}},
            {'@id': '/api/tasks/731', assignedTo: '', previous: null, next: null, packages: [], tour: {'@id': '/api/tours/111'}}
        ]
        const linkedTasksIds = []

        const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds, true)

        expect(actions).toStrictEqual([])
    })

    it('should return actions for several tasks into an assigned tour', () => {
        const selectedTasks = [
            {'@id': '/api/tasks/730', assignedTo: 'admin', isAssigned: true, previous: null, next: null, packages: [], tour: {'@id': '/api/tours/111'}},
            {'@id': '/api/tasks/731', assignedTo: 'admin', isAssigned: true, previous: null, next: null, packages: [], tour: {'@id': '/api/tours/111'}}
        ]
        const unassignedTasks = []
        const linkedTasksIds = []

        const actions = getAvailableActionsForTasks(selectedTasks, unassignedTasks, linkedTasksIds, true)

        expect(actions).toStrictEqual([])
    })

    describe('subcontracting', () => {
        const pickup = {'@id': '/api/tasks/729', type: 'PICKUP', status: 'TODO', isAssigned: false, previous: null, next: '/api/tasks/730', packages: [], tags: []}
        const dropoff = {'@id': '/api/tasks/730', type: 'DROPOFF', status: 'TODO', isAssigned: false, previous: '/api/tasks/729', next: null, packages: [], tags: []}
        const linkedTasksIds = ['/api/tasks/729', '/api/tasks/730']

        it('should offer sending an unassigned delivery to a partner coop', () => {
            const actions = getAvailableActionsForTasks([pickup, dropoff], [pickup, dropoff], linkedTasksIds, false, true)

            expect(actions).toContain(SEND_TO_SUBCONTRACTOR)
        })

        it('should not offer it when subcontracting is off', () => {
            const actions = getAvailableActionsForTasks([pickup, dropoff], [pickup, dropoff], linkedTasksIds, false, false)

            expect(actions).not.toContain(SEND_TO_SUBCONTRACTOR)
        })

        it('should not offer it for a task that is not part of a delivery', () => {
            const standalone = {...pickup, '@id': '/api/tasks/800', next: null}

            const actions = getAvailableActionsForTasks([standalone], [standalone], linkedTasksIds, false, true)

            expect(actions).not.toContain(SEND_TO_SUBCONTRACTOR)
        })

        it('should not offer it for a started task', () => {
            const started = {...dropoff, status: 'DOING'}

            const actions = getAvailableActionsForTasks([pickup, started], [pickup, started], linkedTasksIds, false, true)

            expect(actions).not.toContain(SEND_TO_SUBCONTRACTOR)
        })

        it('should still allow assigning a delivery awaiting a partner coop, but not sending it again', () => {
            const awaiting = {...pickup, subcontract: {state: 'pending', subcontractor: 'Coop B'}}

            const actions = getAvailableActionsForTasks([awaiting], [awaiting], linkedTasksIds, false, true)

            expect(actions).toContain(ASSIGN_MULTI)
            expect(actions).not.toContain(SEND_TO_SUBCONTRACTOR)
        })

        it('should only offer cancelling a delivery a partner coop accepted', () => {
            const accepted = {...pickup, subcontract: {state: 'accepted', subcontractor: 'Coop B'}}

            const actions = getAvailableActionsForTasks([accepted], [accepted], linkedTasksIds, false, true)

            expect(actions).toStrictEqual([CANCEL_MULTI])
        })

        it('should offer doing again a delivery that failed at a partner coop', () => {
            const failed = {...dropoff, status: 'FAILED', subcontract: {state: 'failed', subcontractor: 'Coop B'}}

            expect(getAvailableActionsForTasks([failed], [failed], linkedTasksIds, false, true)).toStrictEqual([RETRY_FAILED_DELIVERY])
            expect(getAvailableActionsForTasks([failed], [failed], linkedTasksIds, false, false)).toStrictEqual([])
        })

        it('should leave a failed delivery we did for a contractor to it', () => {
            const failed = {...dropoff, status: 'FAILED', metadata: {subcontract_ref: 'a.coopcycle.org/tasks/13'}, subcontract: {state: 'failed', subcontractor: 'Coop C'}}

            expect(getAvailableActionsForTasks([failed], [failed], linkedTasksIds, false, true)).toStrictEqual([])
        })

        it('should offer nothing once a partner coop is done with a task', () => {
            const done = {...pickup, status: 'DONE', subcontract: {state: 'accepted', subcontractor: 'Coop B'}}
            const completed = {...dropoff, status: 'DONE', subcontract: {state: 'completed', subcontractor: 'Coop B'}}

            expect(getAvailableActionsForTasks([done], [done], linkedTasksIds, false, true)).toStrictEqual([])
            expect(getAvailableActionsForTasks([completed], [completed], linkedTasksIds, false, true)).toStrictEqual([])
        })

        describe('for a contractor', () => {
            const forContractor = {...pickup, metadata: {subcontract_ref: 'a.coopcycle.org/tasks/12'}}

            it('should offer giving it back instead of cancelling it', () => {
                const actions = getAvailableActionsForTasks([forContractor], [forContractor], linkedTasksIds, false, true)

                expect(actions).toContain(GIVE_BACK_TO_CONTRACTOR)
                expect(actions).not.toContain(CANCEL_MULTI)
                expect(actions).toContain(ASSIGN_MULTI)
            })

            it('should not offer cancelling it when subcontracting is off', () => {
                const actions = getAvailableActionsForTasks([forContractor], [forContractor], linkedTasksIds, false, false)

                expect(actions).not.toContain(GIVE_BACK_TO_CONTRACTOR)
                expect(actions).not.toContain(CANCEL_MULTI)
            })

            it('should not offer giving back a finished task', () => {
                const done = {...forContractor, status: 'DONE'}

                const actions = getAvailableActionsForTasks([done], [done], linkedTasksIds, false, true)

                expect(actions).not.toContain(GIVE_BACK_TO_CONTRACTOR)
            })

            it('should only offer giving it back when we handed it to a subcontractor in turn', () => {
                const handedOn = {...forContractor, subcontract: {state: 'accepted', subcontractor: 'Coop C'}}

                const actions = getAvailableActionsForTasks([handedOn], [handedOn], linkedTasksIds, false, true)

                expect(actions).toEqual([GIVE_BACK_TO_CONTRACTOR])
            })

            it('should not offer giving back several tasks at once', () => {
                const dropoffForContractor = {...dropoff, metadata: {subcontract_ref: 'a.coopcycle.org/tasks/13'}}

                const actions = getAvailableActionsForTasks([forContractor, dropoffForContractor], [forContractor, dropoffForContractor], linkedTasksIds, false, true)

                expect(actions).not.toContain(GIVE_BACK_TO_CONTRACTOR)
                expect(actions).not.toContain(CANCEL_MULTI)
            })
        })
    })
})
