// Remembers which folders of the topologies sidebar are open in this browser tab
// (sessionStorage, like the active tab of Tabs), so they stay open after navigation and reload.
const STORAGE_KEY = 'topologySidebarExpandedFolders'

function readExpanded(): Set<string> {
  try {
    const stored = sessionStorage.getItem(STORAGE_KEY)
    const ids: unknown = stored ? JSON.parse(stored) : []
    return new Set(Array.isArray(ids) ? ids.filter((id): id is string => typeof id === 'string') : [])
  } catch {
    return new Set()
  }
}

export function useExpandedFolders() {
  const isFolderExpanded = (folderId: string): boolean => readExpanded().has(folderId)

  const setFolderExpanded = (folderId: string, expanded: boolean) => {
    const ids = readExpanded()
    if (expanded) {
      ids.add(folderId)
    } else {
      ids.delete(folderId)
    }
    try {
      sessionStorage.setItem(STORAGE_KEY, JSON.stringify([...ids]))
    } catch {
      // Storage full or unavailable: the folder state is only kept in memory
    }
  }

  return { isFolderExpanded, setFolderExpanded }
}
