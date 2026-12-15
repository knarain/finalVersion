'use client'

import { backendBase } from "@/lib/backend-base"
import { useState, useEffect } from 'react'
import { Check } from "lucide-react"
import { Photo } from "./editorial"
import axios from 'axios'
import { Details } from "./studio-dialog"

interface Package {
  id: number
  category: string
  name: string
  price: number | string
  features: string[]
  is_active: boolean
}

function eventNames(category: string) {
  return category.split(/\s*[/|,;]\s*/).map(name => name.trim()).filter(Boolean)
}

function eventLabel(category: string) {
  if (eventNames(category).length > 1) return "Other Celebrations"
  return category.replace(/\s+packages?$/i, "")
}

function price(value: Package["price"]) {
  return "\u20b9" + Number(value).toLocaleString("en-IN", { maximumFractionDigits: 20 })
}

function PackageInfo({ item }: { item: Package }) {
  return <>
    <h3>{item.name}</h3>
    <strong>{price(item.price)}</strong>
    <ul>{item.features.map((feature, index) => (
      <li key={index}><Check aria-hidden size={16} strokeWidth={1.6}/>{feature}</li>
    ))}</ul>
  </>
}

export function PackagesGrid() {
  const [packages, setPackages] = useState<Package[]>([])
  const [category, setCategory] = useState("")
  const [comparing, setComparing] = useState(false)
  const [loading, setLoading] = useState(true)
  const [selectedPackage, setSelectedPackage] = useState<Package | null>(null)

  useEffect(() => {
    fetchPackages()
  }, [])

  const fetchPackages = async () => {
    try {
      const res = await axios.get(`${backendBase}/api/packages`)
      const data = res.data.results?.data || []
      const parsed = data
        .filter((pkg: Package) => Number(pkg.is_active) === 1)
        .map((pkg: any) => ({
          ...pkg,
          features: typeof pkg.features === 'string' ? JSON.parse(pkg.features) : pkg.features ?? []
        }))
      
      setPackages(parsed)
    } catch (err) {
      console.error('Failed to fetch packages:', err)
    } finally {
      setLoading(false)
    }
  }

  const categories = Array.from(new Set(packages.map(item => item.category)))
    .sort((a, b) => eventNames(a).length - eventNames(b).length)
  const active = categories.includes(category) ? category : categories[0]
  if (loading) return <p role="status">Loading collections...</p>
  if (!active) return <p>Please <a href="#contact" className="ink">contact us</a> for availability.</p>

  const tiers = packages.filter(item => item.category === active)
  const events = eventNames(active)
  const photos = /wedding/i.test(active) ? [1, 2, 0, 3] : [4, 3, 1, 0]
  const services = Array.from(new Set(tiers.flatMap(item => item.features)))

  return <>
    <div className="filters" role="group" aria-label="Event category">
      {categories.map(item => {
        const label = eventLabel(item)
        const duplicate = categories.some(other => other !== item && eventLabel(other) === label)
        return <button key={item} aria-pressed={active === item} onClick={() => setCategory(item)}>
          {duplicate ? eventNames(item)[0] + " & more" : label}
        </button>
      })}
    </div>
    <div key={active} className="collection">
      {events.length > 1 && <p className="event-list">{events.join(" \u00b7 ")}</p>}
      <div className="package-grid">
        {tiers.map((item, index) => (
          <article key={item.id} className="tier" style={{animationDelay: Math.min(index, 5) * 75 + "ms"}}
            onClick={() => setSelectedPackage(item)}>
            <div className="tier-photo"><Photo index={photos[index % photos.length]}/></div>
            <PackageInfo item={item}/>
            <button className="tier-button" aria-label={`View details for ${item.name}`}>View Details</button>
            <a href="#contact" onClick={event => event.stopPropagation()}>Enquire</a>
          </article>
        ))}
      </div>
      {tiers.length > 1 && <button className="ink" onClick={() => setComparing(true)}>Compare Packages</button>}
    </div>
    {selectedPackage && <Details label={selectedPackage.name} close={() => setSelectedPackage(null)}>
      <div className="package-info">
        <span className="eyebrow">{selectedPackage.category}</span>
        <PackageInfo item={selectedPackage}/>
        <a className="tier-button" href="#contact" onClick={() => setSelectedPackage(null)}>Get This Package</a>
      </div>
    </Details>}
    {comparing && <Details label="Compare packages" close={() => setComparing(false)}>
      <h2>Compare Packages</h2>
      <div className="comparison" tabIndex={0} role="region" aria-label="Package comparison">
        <table>
          <caption>{active}</caption>
          <thead><tr><th scope="col">Inclusions</th>{tiers.map(item =>
            <th key={item.id} scope="col">{item.name}<br/>{price(item.price)}</th>)}</tr></thead>
          <tbody>{services.map(service => <tr key={service}>
            <th scope="row">{service}</th>
            {tiers.map(item => <td key={item.id}>{item.features.includes(service)
              ? <Check aria-label="Included" size={18}/> : <span aria-label="Not listed">&mdash;</span>}</td>)}
          </tr>)}</tbody>
        </table>
      </div>
    </Details>}
  </>
}
