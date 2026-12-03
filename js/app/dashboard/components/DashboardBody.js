import React, { useEffect } from 'react'
import { useSelector } from 'react-redux'
import Split from 'react-split'
import clsx from 'clsx'

import LeafletMap from './LeafletMap'
import RightPanel from './RightPanel'
import TimelineView from './timeline/TimelineView'
import { selectIsTimelineView } from '../redux/selectors'

/**
 * The two views of the board, and the switch between them.
 *
 * The map view is hidden rather than unmounted. It is not only that tearing
 * Leaflet down and building it back up loses the zoom, the clustering and a few
 * hundred markers: RightPanel is also where the page's own work lives -- it
 * dismisses the loading animation, loads the fleet, holds the hotkeys, the
 * context menus and the toasts. Unmounting it would leave the loader spinning
 * over a timeline that had already finished drawing.
 *
 * The *wrapper* is what gets hidden, never a Split child: react-split writes
 * inline sizes onto its children and puts its gutters in the DOM, so hiding one
 * child leaves a stray gutter and an aside sized against nothing.
 */
export default function DashboardBody({ loadingAnim, mapRef, onResize }) {

  const isTimeline = useSelector(selectIsTimelineView)

  // Leaflet measures nothing while it is display:none, so it has to be told to
  // look again once it is back. In an effect, not in the click handler: the
  // style has to have been applied first.
  useEffect(() => {
    if (!isTimeline && mapRef.current) {
      mapRef.current.invalidateSize()
    }
  }, [ isTimeline, mapRef ])

  return (
    <>
      <div className={ clsx('dashboard__content', { 'd-none': isTimeline }) }>
        <Split
          sizes={ [ 75, 25 ] }
          style={{ display: 'flex', width: '100%', height: '100%' }}
          onDrag={ onResize }
          onDragEnd={ () => mapRef.current && mapRef.current.invalidateSize() }>
          <div className="dashboard__map">
            <div className="dashboard__map-container">
              <svg xmlns="http://www.w3.org/2000/svg"
                className="arrow-container"
                style={{ position: 'absolute', top: '0px', left: '0px', width: '100%', height: '100%', overflow: 'visible', pointerEvents: 'none' }}
              >
                <defs>
                  <marker id="custom_arrow" markerWidth="4" markerHeight="4" refX="2" refY="2">
                    <circle cx="2" cy="2" r="2" stroke="none" fill="#3498DB"/>
                  </marker>
                </defs>
              </svg>
              <LeafletMap onLoad={ (e) => {
                // It seems like a bad way to get a ref to the map,
                // but we can't use the ref prop
                mapRef.current = e.target
              }} />
            </div>
          </div>
          <aside className="dashboard__aside">
            <RightPanel loadingAnim={ loadingAnim } />
          </aside>
        </Split>
      </div>
      { isTimeline && <TimelineView /> }
    </>
  )
}
