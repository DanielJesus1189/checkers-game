/**
 * Geometry of the 1-32 board. This file only maps squares to grid cells for
 * rendering; every rule decision stays on the WebSocket server.
 */
export const squareToCoords = (square) => {
  if (!Number.isInteger(square) || square < 1 || square > 32) return null
  const row = Math.floor((square - 1) / 4)
  const index = (square - 1) % 4
  const col = row % 2 === 0 ? 7 - 2 * index : 6 - 2 * index
  return { row, col }
}

export const coordsToSquare = (row, col) => {
  if (!Number.isInteger(row) || !Number.isInteger(col)) return null
  if (row < 0 || row > 7 || col < 0 || col > 7) return null
  if ((row + col) % 2 !== 1) return null
  const index = row % 2 === 0 ? (7 - col) / 2 : (6 - col) / 2
  if (!Number.isInteger(index) || index < 0 || index > 3) return null
  return 4 * row + 1 + index
}

/**
 * Rows of visual cells for the given viewer. White always sees its own pieces
 * at the bottom; black gets the mirrored board.
 */
export const boardRows = (viewerColor = 'white') => {
  const rows = []
  for (let displayRow = 0; displayRow < 8; displayRow += 1) {
    const cells = []
    for (let displayCol = 0; displayCol < 8; displayCol += 1) {
      const row = viewerColor === 'black' ? displayRow : 7 - displayRow
      const col = viewerColor === 'black' ? 7 - displayCol : displayCol
      cells.push({ row, col, square: coordsToSquare(row, col) })
    }
    rows.push(cells)
  }
  return rows
}
