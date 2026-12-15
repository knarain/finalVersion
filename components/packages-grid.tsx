'use client'

import { useState, useEffect } from 'react'
import axios from 'axios'
import { Details } from "./studio-dialog"

interface Package {
  id: number
  category: string
  name: string
  price: number
  features: string[]
  is_active: boolean
}

interface GroupedPackage {
  name: string
  packages: Package[]
}

export function PackagesGrid() {
  const [groupedPackages, setGroupedPackages] = useState<GroupedPackage[]>([])
  const [loading, setLoading] = useState(true)
  const [selectedPackage, setSelectedPackage] = useState<Package | null>(null)

  useEffect(() => {
    fetchPackages()
  }, [])

  const fetchPackages = async () => {
    try {
      const res = await axios.get(`${process.env.NEXT_PUBLIC_API_BASE_URL}/api/packages`)
      const data = res.data.results?.data || []
      const parsed = data
        .filter((pkg: any) => pkg.is_active)
        .map((pkg: any) => ({
          ...pkg,
          features: typeof pkg.features === 'string' ? JSON.parse(pkg.features) : pkg.features
        }))
      
      const grouped = parsed.reduce((acc: GroupedPackage[], pkg: Package) => {
        const existing = acc.find(g => g.name === pkg.name)
        if (existing) {
          existing.packages.push(pkg)
        } else {
          acc.push({ name: pkg.name, packages: [pkg] })
        }
        return acc
      }, [])
      
      setGroupedPackages(grouped)
    } catch (err) {
      console.error('Failed to fetch packages:', err)
    } finally {
      setLoading(false)
    }
  }

  const [collection, setCollection] = useState(0)
  const group = groupedPackages[collection]
  if (loading) return <p role="status">Loading collections...</p>
  if (!group) return <p>Please <a href="#contact" className="ink">contact us</a> for availability.</p>

  function contents(pkg: Package) {
    const price = Number(pkg.price).toLocaleString("en-IN", {maximumFractionDigits: 20})
    return <>
      <div><h3>{pkg.category}</h3><strong>&#8377;{price}</strong></div>
      <ul>{pkg.features?.map((feature,i)=><li key={i}>{feature}</li>)}</ul>
    </>
  }
  return <>
    <div className="filters">{groupedPackages.map((item,i)=>
      <button key={item.name} aria-pressed={collection===i} onClick={()=>setCollection(i)}>{item.name}</button>)}</div>
    {group.packages.map(pkg=><article key={pkg.id} className="tier" onClick={()=>setSelectedPackage(pkg)}>
      {contents(pkg)}
      <button className="ink" aria-label={`View details for ${pkg.category}`}>View Details</button>
    </article>)}
    {selectedPackage && <Details label={selectedPackage.name} close={()=>setSelectedPackage(null)}>
      <span className="eyebrow">{selectedPackage.name}</span>
      {contents(selectedPackage)}
      <a className="ink" href="#contact" onClick={()=>setSelectedPackage(null)}>Get This Package</a>
    </Details>}
  </>
}
