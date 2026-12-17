import React from 'react'
import moment from 'moment'
import { nowToPercentage, timeframeToPercentage } from '../redux/utils'
import { subscribeToNowTick } from './useNowTick'

const TODAY = moment().format('YYYY-MM-DD')

class NowCursor extends React.Component {

  constructor(props) {
    super(props)

    this.state = {
      left: nowToPercentage() * 100,
    }

    this.tick = this.tick.bind(this)
  }

  componentDidMount () {
    this.unsubscribe = subscribeToNowTick(this.tick)
  }

  componentWillUnmount() {
    this.unsubscribe()
  }

  tick() {
    this.setState({
      left: nowToPercentage() * 100,
    })
  }

  render() {

    return (
      <span className="task__eta__now" style={{ left: `${this.state.left.toFixed(4)}%` }}></span>
    )
  }
}

class TaskEta extends React.Component {

  constructor(props) {
    super(props)

    this.state = {
      timeframeLeft: 0,
      timeframeWidth: 0,
    }
  }

  shouldComponentUpdate(nextProps) {
    if (nextProps.after === this.props.after && nextProps.before === this.props.before) {
      return false
    }

    return true
  }

  render() {

    const [ percentAfter, percentBefore ] = timeframeToPercentage(
      [ this.props.after, this.props.before ],
      moment(this.props.date)
    )
    const isSameDay = moment(this.props.date).format('YYYY-MM-DD') === TODAY
    const timeframeLeft = (percentAfter * 100)
    const timeframeWidth = ((percentBefore - percentAfter) * 100)

    return (
      <span className="task__eta">
        <span className="task__eta__timeframe" style={{ left: `${timeframeLeft.toFixed(4)}%`, width: `${timeframeWidth.toFixed(4)}%` }}></span>
        { isSameDay && <NowCursor /> }
      </span>
    )
  }
}

export default TaskEta
