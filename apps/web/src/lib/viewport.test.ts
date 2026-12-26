import { describe, expect, it } from 'vitest';

import { boundsOf, fitZoom, initialViewport } from './viewport';
import type { Bounds } from './viewport';

const PANE = { width: 1040, height: 956 };

/** Where a graph-space point lands in the pane under a viewport. */
function project(point: number, offset: number, zoom: number): number {
  return point * zoom + offset;
}

describe('boundsOf', () => {
  it('spans position through position plus size', () => {
    expect(
      boundsOf([
        { position: { x: 0, y: 0 }, width: 240, height: 56 },
        { position: { x: 320, y: 92 }, width: 240, height: 56 },
      ]),
    ).toEqual({ minX: 0, minY: 0, maxX: 560, maxY: 148 });
  });

  it('returns null for an empty graph', () => {
    expect(boundsOf([])).toBeNull();
  });

  it('treats a node without a declared size as a point', () => {
    expect(boundsOf([{ position: { x: 10, y: 20 } }])).toEqual({
      minX: 10,
      minY: 20,
      maxX: 10,
      maxY: 20,
    });
  });
});

describe('initialViewport', () => {
  /** The real demo graph: seven layers, far wider than the pane. */
  const wide: Bounds = { minX: 0, minY: 0, maxX: 2160, maxY: 516 };
  /** A small graph that fits with room to spare. */
  const small: Bounds = { minX: 0, minY: 0, maxX: 500, maxY: 200 };

  it('never zooms out past the readable floor, even when the graph will not fit', () => {
    // Fitting this would need ~0.42, which renders 14px labels at six.
    const { zoom } = initialViewport(wide, PANE, { minZoom: 0.75 });

    expect(zoom).toBe(0.75);
  });

  it('never zooms in past 1, so a two-node graph is not blown up', () => {
    expect(initialViewport(small, PANE, { minZoom: 0.75 }).zoom).toBe(1);
  });

  it('fits when fitting is legible', () => {
    const bounds: Bounds = { minX: 0, minY: 0, maxX: 1200, maxY: 400 };
    const { zoom } = initialViewport(bounds, PANE, { minZoom: 0.5, padding: 0 });

    expect(zoom).toBeCloseTo(1040 / 1200, 5);
  });

  it('shows the leading edge when the graph overflows horizontally', () => {
    // The left-most column holds the routes. Centring the overflow would
    // push them off-screen and open the view on the middle of a call path.
    const { x, zoom } = initialViewport(wide, PANE, { minZoom: 0.75, padding: 0.08 });
    const leftEdge = project(wide.minX, x, zoom);

    expect(leftEdge).toBeGreaterThanOrEqual(0);
    expect(leftEdge).toBeLessThan(PANE.width / 2);
  });

  it('centres an axis that has room rather than pinning it to the edge', () => {
    const { x, y, zoom } = initialViewport(small, PANE, { minZoom: 0.75 });

    const centreX = project((small.minX + small.maxX) / 2, x, zoom);
    const centreY = project((small.minY + small.maxY) / 2, y, zoom);

    expect(centreX).toBeCloseTo(PANE.width / 2, 5);
    expect(centreY).toBeCloseTo(PANE.height / 2, 5);
  });

  it('centres the short axis of a graph that overflows only on the long one', () => {
    const { y, zoom } = initialViewport(wide, PANE, { minZoom: 0.75 });
    const centreY = project((wide.minY + wide.maxY) / 2, y, zoom);

    expect(centreY).toBeCloseTo(PANE.height / 2, 5);
  });

  it('respects a negative origin, which layer centring produces', () => {
    const shifted: Bounds = { minX: -400, minY: -300, maxX: 1760, maxY: 216 };
    const { x, zoom } = initialViewport(shifted, PANE, { minZoom: 0.75 });

    expect(project(shifted.minX, x, zoom)).toBeGreaterThanOrEqual(0);
  });

  it('falls back to an identity viewport with nothing to frame', () => {
    expect(initialViewport(null, PANE)).toEqual({ x: 0, y: 0, zoom: 1 });
  });

  it('does not divide by a zero-sized pane', () => {
    const { zoom } = initialViewport(wide, { width: 0, height: 0 });

    expect(Number.isFinite(zoom)).toBe(true);
  });
});

describe('fitZoom', () => {
  const PANE_ONLY = { width: 1000, height: 1000 };

  it('reports the zoom that would exactly fit, unclamped', () => {
    // Unclamped is the point: callers need to know a chain would only fit
    // at 0.4 so they can decline to frame it at all.
    const bounds: Bounds = { minX: 0, minY: 0, maxX: 2000, maxY: 200 };

    expect(fitZoom(bounds, PANE_ONLY, 0)).toBeCloseTo(0.5, 5);
  });

  it('is bound by whichever axis is tighter', () => {
    const tall: Bounds = { minX: 0, minY: 0, maxX: 200, maxY: 4000 };

    expect(fitZoom(tall, PANE_ONLY, 0)).toBeCloseTo(0.25, 5);
  });

  it('separates a chain that can be framed legibly from one that cannot', () => {
    // The decision the canvas makes on every selection: frame the chain,
    // or centre the selected node because framing would clip it away.
    // At 0.2 padding only 60% of the pane is usable, so the cut-off sits
    // near 830px of chain — about three layers of the demo graph.
    const short: Bounds = { minX: 0, minY: 0, maxX: 600, maxY: 300 };
    const long: Bounds = { minX: 0, minY: 0, maxX: 2160, maxY: 516 };

    expect(fitZoom(short, { width: 1040, height: 956 }, 0.2)).toBeGreaterThanOrEqual(0.75);
    expect(fitZoom(long, { width: 1040, height: 956 }, 0.2)).toBeLessThan(0.75);
  });

  it('does not divide by nothing', () => {
    expect(fitZoom(null, PANE_ONLY)).toBe(1);
    expect(fitZoom({ minX: 0, minY: 0, maxX: 10, maxY: 10 }, { width: 0, height: 0 })).toBe(1);
  });
});
