import React from 'react'
import { connect } from 'react-redux'
import { withTranslation, useTranslation } from 'react-i18next'
import moment from 'moment'
import { useContextMenu } from 'react-contexify'
import _ from 'lodash'
import { Draggable } from "@hello-pangea/dnd"


import { setCurrentTask, toggleTask, selectTask, selectTasksByIds } from '../redux/actions'
import { selectSettings, selectStandaloneTasks, selectVisibleTaskIds, selectLoadingTaskIds } from '../redux/selectors'
import { selectSelectedDate, selectTasksWithColor } from '../../coopcycle-frontend-js/logistics/redux'

import { addressAsText } from '../utils'
import TaskEta from './TaskEta'
import { isAwaitingSubcontractor, isDoneBySubcontractor, isForContractor } from '../utils/subcontract'
import { useNow } from '../utils/useNow'
import { getTaskPackages, getTaskVolumeUnits, selectTaskById } from '../../../shared/src/logistics/redux/selectors'
import { formatVolumeUnits, formatWeight } from '../redux/utils'
import { toast } from 'react-toastify'
import i18next from 'i18next'
import { formatTaskNumber } from '../../utils/taskUtils';

moment.locale($('html').attr('lang'))

const TaskComments = ({ task }) => {
  switch(task.type) {
    case 'PICKUP':
      if (task.metadata?.order_notes && task.metadata.order_notes.length){
        return <i className="fa fa-comments ml-2"></i>;
      }
      return null;
    case 'DROPOFF':
      if (task.address.description && task.address.description.length) {
        return <i className="fa fa-comments ml-2"></i>;
      }
      return null;
    default:
      return null;
  }
}

const TaskZeroWaste = ({ task }) => {
  if (task.metadata?.zero_waste) {
    return <i className="fa fa-recycle ml-2"></i>;
  }

  return null;
}

const TaskCaption = ({ task }) => {

  const { t } = useTranslation()

  return (
    <span>
      <span className="mr-1">
        <span className="text-monospace font-weight-bold">
          { formatTaskNumber(task) }
        </span>
        {/* keep the task ID displayed for the web dispatcher while migrating the client code as the rider sees the task ID in the app */}
        <span className='text-muted ml-1'>
          {`#${ task.id }`}
        </span>
      </span>
      { (task.orgName && !_.isEmpty(task.orgName)) && (
        <span>
          <span>{ task.orgName }</span>
          <span className="mx-1">›</span>
        </span>
      ) }
      <span>{ addressAsText(task.address) }</span>
      <span className="mx-1">·</span>
      <span>
      { t('ADMIN_DASHBOARD_TASK_TIME_RANGE', {
        after: moment(task.after).format('LT'),
        before: moment(task.before).format('LT'),
      }) }
      </span>
    </span>
  )
}

const TaskAttrs = ({ task }) => {
  if (task.images && task.images.length > 0) {

    return (
      <span className="task__attrs">
        <i className="fa fa-camera"></i>
      </span>
    )
  }

  return null
}

const TaskTags = ({ task }) => {
  if (task.tags.length > 0) {

    return (
      <span className="task__tags">
        { task.tags.map(tag => (
          <i key={ tag.slug } className="fa fa-circle" style={{ color: tag.color }}></i>
        )) }
      </span>
    )
  }

  return null
}

// Who else is in the delivery, kept as small as the tag dots next to it:
// "⏱ Coop B · 12 min" until it answers, then "🤝 Coop B": its couriers do the task.
// At the subcontractor's, a purple 🤝 says another coop sent it to us: its name
// is already the store name on the card. In a chain (A → B → C), B sees both.
const TaskSubcontract = ({ task }) => {
  const { t } = useTranslation()

  const forContractor = isForContractor(task)
  const awaiting = isAwaitingSubcontractor(task)
  const doneBySubcontractor = isDoneBySubcontractor(task)

  if (!forContractor && !awaiting && !doneBySubcontractor) {
    return null
  }

  return (
    <span className="task__subcontract">
      { forContractor ? (
        <i
          className="fa fa-handshake-o task__subcontract--for-contractor"
          title={ t('ADMIN_DASHBOARD_FOR_CONTRACTOR', { name: task.orgName }) }
          data-testid="task-for-contractor"></i>
      ) : null }
      { awaiting ? <AwaitingSubcontractor task={ task } /> : null }
      { doneBySubcontractor ? (
        <span
          className="task__subcontract--done"
          title={ t('ADMIN_DASHBOARD_DONE_BY_SUBCONTRACTOR', { name: task.subcontract.subcontractor }) }>
          <i className="fa fa-handshake-o"></i> { task.subcontract.subcontractor }
        </span>
      ) : null }
    </span>
  )
}

// The tasks come back to us when it expires: say how long is left
const AwaitingSubcontractor = ({ task }) => {
  const { t } = useTranslation()
  const now = useNow(15000)

  const { subcontractor, expiresAt } = task.subcontract
  const minutesLeft = expiresAt ? Math.max(0, Math.ceil(moment(expiresAt).diff(now, 'minutes', true))) : null

  return (
    <span
      className="task__subcontract--awaiting"
      title={ t('ADMIN_DASHBOARD_AWAITING_SUBCONTRACTOR', { name: subcontractor }) }
      data-testid="task-awaiting-subcontractor">
      <i className="fa fa-clock-o"></i> { subcontractor }
      { minutesLeft !== null ? ` · ${t('ADMIN_DASHBOARD_AWAITING_SUBCONTRACTOR_LEFT', { count: minutesLeft })}` : null }
    </span>
  )
}

const TaskIconRight = ({ task, onRemove }) => {

  const { t } = useTranslation()

  if (task.status === 'DONE') {
    return (
      <span className="task__icon task__icon--right">
        <i className="fa fa-check"></i>
      </span>
    )
  }

  if (task.isAssigned) {
    switch (task.status) {
    case 'TODO':
      return (
        <a
          href="#"
          className="task__icon task__icon--right"
          onClick={(e) => {
            e.preventDefault()
            e.stopPropagation()
            onRemove(task)
          }}
          title={ t('ADMIN_DASHBOARD_UNASSIGN_TASK', { id: task.id }) }
        ><i className="fa fa-times"></i></a>
      )

    case 'DOING':
      return (
        <span className="task__icon task__icon--right">
          <i className="fa fa-play"></i>
        </span>
      )

    case 'FAILED':
      return (
        <span className="task__icon task__icon--right">
          <i className="fa fa-warning"></i>
        </span>
      )
    }
  }

  if (typeof onRemove === 'function') {

    return (
      <a
        href="#"
        className="task__icon task__icon--right"
        onClick={(e) => {
          e.preventDefault()
          e.stopPropagation()
          onRemove(task)
        }}
        title={ t('ADMIN_DASHBOARD_UNASSIGN_TASK', { id: task.id }) }
      ><i className="fa fa-times"></i></a>
    )
  }

  return null
}

class Task extends React.Component {

  constructor(props) {
    super(props)

    this.onClick = this.onClick.bind(this)
    this.onDoubleClick = this.onDoubleClick.bind(this)
    this.prevent = false
  }

  // @see https://css-tricks.com/snippets/javascript/bind-different-events-to-click-and-double-click/

  onClick(e) {
    e.stopPropagation()
    const multiple = (e.ctrlKey || e.metaKey)
    this.timer = setTimeout(() => {
      if (!this.prevent) {
        if (e.shiftKey && this.props.selectedTasks.length > 0) {
          if (this.props.task.isAssigned) {
            toast.warn(i18next.t("ADMIN_DASHBOARD_ONLY_UNASSIGNED_WITH_SHIFT"))
          } else {
            const standaloneTaskIds = this.props.standaloneTasks.map(t => t['@id'])
            const taskPosition = standaloneTaskIds.findIndex(id => id === this.props.task['@id'])

            const latestSelectedTaskId = this.props.selectedTasks.slice(-1).at(0)
            const latestSelectedTaskPosition = standaloneTaskIds.findIndex(id => id === latestSelectedTaskId)
  
            const startIndex = taskPosition > latestSelectedTaskPosition ? latestSelectedTaskPosition : taskPosition 
            const endIndex =  taskPosition > latestSelectedTaskPosition ? taskPosition + 1 : latestSelectedTaskPosition + 1

            const toSelect = taskPosition > latestSelectedTaskPosition ? [...this.props.selectedTasks, ...standaloneTaskIds.slice(startIndex, endIndex)] : standaloneTaskIds.slice(startIndex, endIndex)
  
            this.props.selectTasksByIds(
              _.intersection(
                this.props.visibleTaskIds, // user wants only to select tasks visible to theirs ^^
                toSelect
              )
            )
          }
          e.preventDefault()
        } else {
          const { toggleTask, task } = this.props
          toggleTask(task, multiple)
        }
      }
      this.prevent = false
    }, 250)
  }

  onDoubleClick(e) {
    e.stopPropagation()
    clearTimeout(this.timer)
    this.prevent = true

    const { task } = this.props
    this.props.setCurrentTask(task)
  }

  render() {

    // may happen if we reschedule the task and it is improperly unlinked from tasklist in the backend
    if (this.props.task === undefined) {
      return <></>
    }

    const { color, task, selected, isVisible, isLoading, date, showWeightAndVolumeUnit } = this.props

    const classNames = [
      'no-select',
      'list-group-item',
      'list-group-item--' + task.type.toLowerCase(),
      'list-group-item--' + task.status.toLowerCase(),
      'task__draggable'
    ]

    let taskAttributes = {}
    if (task.previous) {
      taskAttributes = Object.assign(taskAttributes, { 'data-previous': task.previous })
    }
    if (task.next) {
      taskAttributes = Object.assign(taskAttributes, { 'data-next': task.next })
    }

    if (selected) {
      classNames.push('task__highlighted')
    }

    if (task.hasIncidents) {
      classNames.push('task__has-incidents')
    }

    const taskProps = {
      ...taskAttributes,
      style: {
        display: isVisible ? 'block' : 'none',
        opacity: isLoading ? 0.5 : 1,
      },
      key: task['@id'],
      className: classNames.join(' '),
      'data-task-id': task['@id'],
      onDoubleClick: this.onDoubleClick,
      onClick: this.onClick,
      onContextMenu: (e) => {
        e.preventDefault()

        this.props.selectTask(task)

        this.props.show({ event: e, props: task})
      }
    }

    const taskContent = (
      <span { ...taskProps }>
        <span className="list-group-item-color" style={{ backgroundColor: color }}></span>
        <span>
          <i className={ 'task__icon task__icon--type fa fa-' + (task.type === 'PICKUP' ? 'cube' : 'arrow-down') }></i>
          {task.metadata?.rescheduled ? <i className="task__icon task__icon--type fa fa-repeat"></i> : null}
          <TaskCaption task={ task } />
          <TaskAttrs task={ task } />
          <TaskTags task={ task } />
          <TaskSubcontract task={ task } />
          <TaskIconRight task={ task } onRemove={ this.props.onRemove } />
          <TaskEta
            after={ task.after }
            before={ task.before }
            date={ date } />
          <TaskComments task={ task } />
          <TaskZeroWaste task={ task } />
          { showWeightAndVolumeUnit ?
            (
              <div className="text-muted">
                <span>{ formatWeight(task.weight) } kg</span>
                <span className="mx-2">|</span>
                <span>{ formatVolumeUnits(getTaskVolumeUnits(task)) } VU</span>
                <span className="mx-2">|</span>
                <span>{ getTaskPackages(task) }</span>
              </div>
            )
            : null
          }
        </span>
      </span>)

    if(this.props.taskWithoutDrag) {
      return taskContent
    } else {
      return (
        <Draggable key={ task['@id'] } draggableId={ task['@id'] } index={ this.props.draggableIndex } isDragDisabled={ isDoneBySubcontractor(task) }>
          {(provided, snapshot) => {
            return (
              <div
                ref={ provided.innerRef }
                { ...provided.draggableProps }
                { ...provided.dragHandleProps }
              >
                { taskContent}
                {(snapshot.isDragging && this.props.selectedTasks.length > 1) && (
                  <div className="task-dragging-number">
                    <span>{ this.props.selectedTasks.length }</span>
                  </div>
                )}
              </div>
              )
            }}
          </Draggable>
      )
    }
  }
}

function mapStateToProps(state, ownProps) {

  let task = selectTaskById(state, ownProps.taskId)

  // may happen if we reschedule the task and it is improperly unlinked from tasklist in the backend
  if (task === undefined) {
    console.error("Could not find task at id " + ownProps.taskId)
    return { task: task}
  }

  const tasksWithColor = selectTasksWithColor(state)

  const color = Object.prototype.hasOwnProperty.call(tasksWithColor, task['@id']) ?
    tasksWithColor[task['@id']] : '#ffffff'

  const visibleTaskIds = selectVisibleTaskIds(state)
  const selectedTasks = state.selectedTasks

  const { showWeightAndVolumeUnit } = selectSettings(state)

  return {
    task: task,
    selectedTasks: selectedTasks,
    selected: -1 !== selectedTasks.indexOf(task['@id']),
    standaloneTasks: selectStandaloneTasks(state),
    color,
    date: selectSelectedDate(state),
    isVisible: _.includes(visibleTaskIds, task['@id']),
    isLoading: selectLoadingTaskIds(state).includes(task['@id']),
    visibleTaskIds: visibleTaskIds,
    showWeightAndVolumeUnit: showWeightAndVolumeUnit
  }
}

function mapDispatchToProps (dispatch) {
  return {
    setCurrentTask: (task) => dispatch(setCurrentTask(task)),
    toggleTask: (task, multiple) => dispatch(toggleTask(task, multiple)),
    selectTask: (task) => dispatch(selectTask(task)),
    selectTasksByIds: (taskIds) => dispatch(selectTasksByIds(taskIds)),
  }
}

function withHooks(ClassComponent) {
  return function CompWithHook(props) {
    const { show } = useContextMenu({
      id: 'task-contextmenu',
    })

    return (
      <ClassComponent
        {...props}
        show={show}
      />
    );
  };
}

export default connect(mapStateToProps, mapDispatchToProps)(withTranslation()(withHooks(Task)))
