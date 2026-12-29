'use client'

import { useState, useEffect } from 'react'
import Link from 'next/link'
import { usePathname } from 'next/navigation'
import { ChevronDown, Folder } from 'lucide-react'
import {backendBase} from '@/lib/backend-base'
import {adminToken} from '@/lib/admin-session'
import { getMenuStructure, MenuModule } from '@/lib/permission-service'

type MenuEntry = MenuModule & {module_info?: MenuModule}

const aliases: Record<string,string> = {
  "/admin/dashboard": "/admin",
  "/admin/profile-settings": "/admin/settings",
  "/admin/packages": "/admin/settings/packages",
  "/admin/user-management": "/admin/users/list",
  "/admin/albums/public": "/admin/public-albums",
  "/admin/albums/private": "/admin/private-albums"
}

function menuUrl(url: string) {
  const path = (url || "").split("#")[0].replace(/\/$/, "")
  return aliases[path] || path
}

function menuItems(entries: MenuEntry[]): MenuModule[] {
  return entries.map(entry => {
    const item = entry.module_info ?? entry
    const children = entry.sub_module_info ?? item.sub_module_info ?? []
    return {...item, url: menuUrl(item.url), sub_module_info: children.map(child =>
      ({...child, url: menuUrl(child.url)})).filter(child => child.url)}
  }).filter(item => item.url || item.sub_module_info.length)
}

const iconMap: Record<string, React.ComponentType<any>> = {
  LayoutDashboard: () => <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 12l2-3m0 0l7-4 7 4M5 9v10a1 1 0 001 1h12a1 1 0 001-1V9m-9 11l4-2m-9-2l4 2m0-5L9 7m4 0l4 2" /></svg>,
  MessageSquare: () => <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z" /></svg>,
  Image: () => <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z" /></svg>,
  FolderOpen: () => <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M3 7v10a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-6l-2-2H5a2 2 0 00-2 2z" /></svg>,
  Lock: () => <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm6-10V7a3 3 0 00-3-3H9a3 3 0 00-3 3v4h12z" /></svg>,
  Users: () => <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-2.239" /></svg>,
  ActivitySquare: () => <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z" /></svg>,
  Settings: () => <svg className="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" /><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" /></svg>,
  Plus: () => <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M12 4v16m8-8H4" /></svg>,
  Shield: () => <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z" /></svg>,
  Key: () => <svg className="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={2} d="M15 7a2 2 0 012 2m4 0a6 6 0 01-7.743 5.743L11 17H9v2H7v2H4a1 1 0 01-1-1v-2.586a1 1 0 01.293-.707l5.964-5.964A6 6 0 1121 9z" /></svg>,
}

const getIcon = (iconName: string) => {
  const IconComponent = iconMap[iconName]
  return IconComponent ? <IconComponent /> : <Folder size={18}/>
}

export default function AdminSidebar() {
  const [businessLinks,setBusinessLinks] = useState<{url:string;name:string}[]>([])
  const [expandedItems, setExpandedItems] = useState<number[]>([])
  const [modules, setModules] = useState<MenuModule[]>([])
  const [loading, setLoading] = useState(true)
  const pathname = usePathname()
  const homepageImagesUrl = "/admin/hero-images"
  const hasHomepageImages = modules.some(item => item.url === homepageImagesUrl ||
    item.sub_module_info?.some(child => child.url === homepageImagesUrl))

  const gallerySettingsUrl="/admin/settings/gallery"
  const hasGallerySettings=modules.some(item=>item.url===gallerySettingsUrl||item.sub_module_info?.some(child=>child.url===gallerySettingsUrl))
  const settingsGroup=modules.find(item=>item.sub_module_info?.length&&(item.url==="/admin/settings"||item.name.toLowerCase()==="settings"))

  useEffect(()=>{
    const controller=new AbortController()
    fetch(backendBase+"/api/admin/business/capabilities",{signal:controller.signal,headers:{Authorization:"Bearer "+adminToken()},cache:"no-store"})
      .then(async response=>{if(!response.ok)return;const {results}=await response.json();const links=[];if(results.clients?.read)links.push({url:"/admin/clients",name:"Clients"});if(results.events?.read)links.push({url:"/admin/events",name:"Events"});if(results.finance?.read)links.push({url:"/admin/payments",name:"Payments"});if(results.documents?.read)links.push({url:"/admin/business-documents",name:"Business documents"});if(results.settings?.read)links.push({url:"/admin/settings/business-documents",name:"Document settings"});setBusinessLinks(links)})
      .catch(()=>{})
    return()=>controller.abort()
  },[])

  useEffect(() => {
    fetchMenuStructure()
    
    const handleMenuUpdate = () => {
      fetchMenuStructure()
    }
    
    window.addEventListener('menuUpdated', handleMenuUpdate)
    return () => window.removeEventListener('menuUpdated', handleMenuUpdate)
  }, [])

  const fetchMenuStructure = async () => {
    try {
      const menuFromStorage = localStorage.getItem('menu')
      if (menuFromStorage) {
        setModules(menuItems(JSON.parse(menuFromStorage)))
      } else {
        const roleIdCookie = document.cookie.split('; ').find(row => row.startsWith('roleId='))?.split('=')[1]
        const roleId = localStorage.getItem('roleId') || roleIdCookie
        if (!roleId) return
        const data = await getMenuStructure(roleId)
        setModules(menuItems(data || []))
      }
    } catch (err) {
      console.error('Failed to load menu:', err)
    } finally {
      setLoading(false)
    }
  }

  useEffect(() => {
    const parent = modules.find(item => item.sub_module_info?.some(child =>
      child.url && pathname.startsWith(child.url))) || (pathname.startsWith(gallerySettingsUrl)?settingsGroup:undefined)
    if (parent) setExpandedItems([parent.id])
  }, [pathname, modules, settingsGroup])

  const toggleSubMenu = (moduleId: number) => {
    setExpandedItems(prev =>
      prev.includes(moduleId)
        ? prev.filter(id => id !== moduleId)
        : [...prev, moduleId]
    )
  }

  const isActive = (url: string) => {
    const path = pathname.replace(/\/$/, '')
    const target = url?.replace(/\/$/, '')
    return !!target && (path === target || (target !== '/admin' && path.startsWith(target + '/')))
  }

  if (loading) {
    return (
      <aside className="w-64 h-screen bg-gray-800 border-r border-gray-700 p-4">
        <div className="animate-pulse space-y-2">
          {[...Array(6)].map((_, i) => (
            <div key={i} className="h-10 bg-gray-700 rounded"></div>
          ))}
        </div>
      </aside>
    )
  }

  return (
      <aside>
        <div className="studio-name"><img src="/icon.svg" alt="" width="38" height="38"/>Rashmi Photography</div>
        <nav className="p-4 space-y-2 flex-1 overflow-y-auto">
          {!modules.length && <Link href="/admin">Dashboard</Link>}
          {modules.map((module, index) => {
            return (
              <div key={`module-${module.id}-${index}`}>
                {module.sub_module_info && module.sub_module_info.length > 0 ? (
                  <>
                    <button
                      aria-expanded={expandedItems.includes(module.id)} onClick={() => toggleSubMenu(module.id)}
                      className={`w-full flex items-center justify-between px-4 py-3 rounded-lg transition-colors ${
                        isActive(module.url)
                          ? 'bg-blue-600 text-white'
                          : 'text-gray-300 hover:bg-gray-700'
                      }`}
                    >
                      <div className="flex items-center gap-3">
                        {getIcon(module.icon)}
                        <span className="font-medium">{module.url === gallerySettingsUrl ? "Gallery Settings" : module.url === homepageImagesUrl ? "Homepage Images" : module.name}</span>
                      </div>
                      <ChevronDown
                        size={18}
                        className={`transition-transform ${
                          expandedItems.includes(module.id) ? 'rotate-180' : ''
                        }`}
                      />
                    </button>

                    {expandedItems.includes(module.id) && (
                      <div className="pl-4 space-y-1 mt-1">
                        {module.sub_module_info.map((subModule, subIndex) => (
                          <Link
                            key={`submodule-${subModule.id}-${subIndex}`}
                            href={subModule.url}
                            className={`flex items-center gap-3 px-4 py-2 rounded-lg text-sm transition-colors ${
                              isActive(subModule.url)
                                ? 'bg-blue-500 text-white'
                                : 'text-gray-400 hover:text-gray-200 hover:bg-gray-700'
                            }`}
                          >
                            {getIcon(subModule.icon)}
                            <span>{subModule.url === gallerySettingsUrl ? "Gallery Settings" : subModule.url === homepageImagesUrl ? "Homepage Images" : subModule.name}</span>
                          </Link>
                        ))}
                        {module===settingsGroup&&!hasGallerySettings&&<Link href={gallerySettingsUrl}
                          aria-current={isActive(gallerySettingsUrl)?"page":undefined}
                          className={isActive(gallerySettingsUrl)?"bg-blue-500 text-white":"text-gray-400 hover:text-gray-200 hover:bg-gray-700"}>
                          {getIcon("Image")}<span>Gallery Settings</span>
                        </Link>}
                      </div>
                    )}
                  </>
                ) : (
                  <Link
                    href={module.url}
                    className={`flex items-center gap-3 px-4 py-3 rounded-lg transition-colors ${
                      isActive(module.url)
                        ? 'bg-blue-600 text-white'
                        : 'text-gray-300 hover:bg-gray-700'
                    }`}
                  >
                    {getIcon(module.icon)}
                    <span className="font-medium">{module.url === gallerySettingsUrl ? "Gallery Settings" : module.url === homepageImagesUrl ? "Homepage Images" : module.name}</span>
                  </Link>
                )}
              </div>
            )
          })}
          {!settingsGroup&&!hasGallerySettings&&<Link href={gallerySettingsUrl}
            aria-current={isActive(gallerySettingsUrl)?"page":undefined}
            className={isActive(gallerySettingsUrl)?"bg-blue-600 text-white":"text-gray-300 hover:bg-gray-700"}>
            {getIcon("Image")}<span>Gallery Settings</span>
          </Link>}
          {businessLinks.filter(link=>!modules.some(item=>item.url===link.url||item.sub_module_info?.some(child=>child.url===link.url))).map(link=><Link key={link.url} href={link.url} aria-current={pathname.startsWith(link.url)?"page":undefined}><Folder size={18}/><span>{link.name}</span></Link>)}
          {!hasHomepageImages && <Link href={homepageImagesUrl}
            aria-current={isActive(homepageImagesUrl) ? "page" : undefined}
            className={isActive(homepageImagesUrl) ? "bg-blue-600 text-white" : "text-gray-300 hover:bg-gray-700"}>
            {getIcon("Image")}<span className="font-medium">Homepage Images</span>
          </Link>}
        </nav>
      </aside>

  )
}
