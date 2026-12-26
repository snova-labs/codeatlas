/**
 * Choosing the opening viewport.
 *
 * Fit-to-view is the obvious default and the wrong one past a certain size.
 * The demo graph is 2160px of layout in a ~1040px pane, so fitting it means
 * 0.42 zoom and six-pixel labels: complete, and unreadable. These helpers
 * put legibility first and let the view overflow, which only shifts the
 * question to *which* part of an overflowing graph you land on.
 *
 * The answer is the left edge. Layout runs left to right by dependency
 * depth, so the left-most column holds the entry points — the routes. A
 * centred overflow clips them, and the first thing you see is the middle of
 * a call path with no visible beginning.
 */

export interface Bounds {
  minX: number;
  minY: number;
  maxX: number;
  maxY: number;
}

export interface Size {
  width: number;
  height: number;
}

export interface Viewport {
  x: number;
  y: number;
  zoom: number;
}

export interface ViewportOptions {
  /** Fraction of the pane kept clear around the content. */
  padding?: number;
  /** Never zoom out past this, even if the graph does not fit. */
  minZoom?: number;
  /** Never zoom in past this, however small the graph. */
  maxZoom?: number;
}

const DEFAULTS = { padding: 0.08, minZoom: 0.75, maxZoom: 1 } as const;

/**
 * The bounding box of positioned, sized nodes. Null when there is nothing
 * to frame.
 */
export function boundsOf(
  nodes: { position: { x: number; y: number }; width?: number; height?: number }[],
): Bounds | null {
  if (nodes.length === 0) {
    return null;
  }

  let minX = Infinity;
  let minY = Infinity;
  let maxX = -Infinity;
  let maxY = -Infinity;

  for (const node of nodes) {
    minX = Math.min(minX, node.position.x);
    minY = Math.min(minY, node.position.y);
    maxX = Math.max(maxX, node.position.x + (node.width ?? 0));
    maxY = Math.max(maxY, node.position.y + (node.height ?? 0));
  }

  return { minX, minY, maxX, maxY };
}

/**
 * The zoom at which a box would exactly fit the pane, unclamped.
 *
 * Callers compare it against the readable floor to decide whether framing
 * something is worth doing at all: below the floor, "frame these nodes"
 * becomes "centre the bounding box and clip both ends", which can leave
 * the very node the user selected off-screen.
 */
export function fitZoom(
  bounds: Bounds | null,
  pane: Size,
  padding: number = DEFAULTS.padding,
): number {
  if (bounds === null || pane.width <= 0 || pane.height <= 0) {
    return 1;
  }

  const width = Math.max(1, bounds.maxX - bounds.minX);
  const height = Math.max(1, bounds.maxY - bounds.minY);

  return Math.min(
    (pane.width * (1 - padding * 2)) / width,
    (pane.height * (1 - padding * 2)) / height,
  );
}

/**
 * The viewport to open on: zoomed to fit where that is legible, and
 * otherwise clamped to the floor and anchored to the graph's leading edge.
 *
 * Returns React Flow's transform directly — `x`/`y` are the pane-space
 * translation applied before scaling, so a point `p` in the graph lands at
 * `p * zoom + x`.
 */
export function initialViewport(
  bounds: Bounds | null,
  pane: Size,
  options: ViewportOptions = {},
): Viewport {
  const padding = options.padding ?? DEFAULTS.padding;
  const minZoom = options.minZoom ?? DEFAULTS.minZoom;
  const maxZoom = options.maxZoom ?? DEFAULTS.maxZoom;

  if (bounds === null || pane.width <= 0 || pane.height <= 0) {
    return { x: 0, y: 0, zoom: 1 };
  }

  const contentWidth = Math.max(1, bounds.maxX - bounds.minX);
  const contentHeight = Math.max(1, bounds.maxY - bounds.minY);

  const usableWidth = pane.width * (1 - padding * 2);
  const usableHeight = pane.height * (1 - padding * 2);

  const fitZoom = Math.min(usableWidth / contentWidth, usableHeight / contentHeight);
  const zoom = Math.min(maxZoom, Math.max(minZoom, fitZoom));

  const scaledWidth = contentWidth * zoom;
  const scaledHeight = contentHeight * zoom;

  // Centre on an axis with room to spare; on an axis that overflows, show
  // the leading edge — the start of the dependency path, not its middle.
  const x =
    scaledWidth <= pane.width
      ? (pane.width - scaledWidth) / 2 - bounds.minX * zoom
      : pane.width * padding - bounds.minX * zoom;

  const y =
    scaledHeight <= pane.height
      ? (pane.height - scaledHeight) / 2 - bounds.minY * zoom
      : pane.height * padding - bounds.minY * zoom;

  return { x, y, zoom };
}
