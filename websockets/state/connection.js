const users = new Map()

/**
 * Associate a socket with the authenticated user resolved by the server.
 * Never store the Sanctum token here.
 */
export const addUser = (socketId, user) => {
    users.set(socketId, user)
}

export const removeUser = (socketId) => {
    const user = users.get(socketId)
    users.delete(socketId)
    return user
}

export const getUser = (socketId) => users.get(socketId)

export const getUserCount = () => users.size
