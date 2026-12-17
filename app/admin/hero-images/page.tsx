"use client"

import axios from "axios"
import {preparePhoto} from "@/lib/upload-images"
import {HomepageImageSections} from "@/components/homepage-image-sections"
import { useCallback, useEffect, useRef, useState, type FormEvent } from "react"
import { adminApi } from "@/components/admin-shell"
import { adminToken } from "@/lib/admin-session"
import { heroUrl, type HeroImage } from "@/lib/hero-images"

const endpoint = adminApi + "/hero-images"

function config() {
  const token = adminToken()
  if (!token) throw new Error("Please sign in again.")
  return { headers: { Authorization: "Bearer " + token }, withCredentials: true }
}

function message(error: unknown) {
  if (axios.isAxiosError(error)) {
    if (error.response?.status === 404) return "Hero image management is unavailable on this server."
    return error.response?.data?.message || "Could not reach the hero image service."
  }
  return error instanceof Error ? error.message : "Unable to complete the request."
}

function encode(file: File) {
  return new Promise<string>((resolve, reject) => {
    const reader = new FileReader()
    reader.onload = () => resolve(String(reader.result))
    reader.onerror = () => reject(new Error("Unable to read the image."))
    reader.readAsDataURL(file)
  })
}

export default function HeroImages() {
  const [rows, setRows] = useState<HeroImage[]>([])
  const [editing, edit] = useState<HeroImage | null>(null)
  const [page, setPage] = useState(1)
  const [pages, setPages] = useState(1)
  const [busy, setBusy] = useState(false)
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState("")
  const [notice, setNotice] = useState("")
  const form = useRef<HTMLFormElement>(null)

  const load = useCallback(async (signal?: AbortSignal) => {
    setLoading(true)
    setError("")
    try {
      const { data } = await axios.get(endpoint, { ...config(), signal, params: {page, page_size: 12} })
      const result = data?.results
      if (!Array.isArray(result?.heroImages)) throw new Error("Unexpected hero image response.")
      setRows(result.heroImages)
      setPages(Number(result.pagination?.total_pages) || 1)
    } catch (err) {
      if (!signal?.aborted) setError(message(err))
    } finally {
      if (!signal?.aborted) setLoading(false)
    }
  }, [page])

  useEffect(() => {
    const controller = new AbortController()
    load(controller.signal)
    return () => controller.abort()
  }, [load])

  async function change(action: () => Promise<unknown>, success: string, deleting = false, newUpload = false) {
    if (busy || loading) return
    setBusy(true)
    setNotice("")
    setError("")
    try {
      const response = await action() as {data?:{results?:{id?:number}}}
      window.dispatchEvent(newUpload
        ? new CustomEvent("homepage-images-updated",{detail:{source:"upload",id:response?.data?.results?.id}})
        : new Event("homepage-images-updated"))
      try { localStorage.setItem("homepage-images-updated", String(Date.now())) } catch { /* Public pages also refresh on focus. */ }
      setNotice(success)
      edit(null)
      form.current?.reset()
      if (deleting && rows.length === 1 && page > 1) setPage(page - 1)
      else await load()
    } catch (err) {
      setError(message(err))
    } finally {
      setBusy(false)
    }
  }

  function save(event: FormEvent<HTMLFormElement>) {
    event.preventDefault()
    const fields = new FormData(event.currentTarget)
    const file = fields.get("image") as File
    change(async () => {
      if (!editing) window.dispatchEvent(new Event("homepage-image-upload-start"))
      const body = {
        image: file.size ? await encode(await preparePhoto(file, () => {})) : undefined,
        display_order: fields.get("order") === "" ? undefined : Number(fields.get("order")),
        is_active: fields.has("active") ? 1 : 0
      }
      return editing ? axios.put(endpoint + "/" + editing.id, body, config()) : axios.post(endpoint, body, config())
    }, editing ? "Photograph updated." : "Photograph uploaded.", false, !editing)
  }

  return <div className="space-y-6">
    <h1>Homepage Images</h1>
    <HomepageImageSections/>
    <h2>Public image library</h2>
    <p>Upload, replace, hide or delete public photographs here. Select their page sections above.</p>
    <form ref={form} key={editing?.id ?? "new"} onSubmit={save} className="bg-gray-800 rounded-lg p-5 space-y-4">
      <h2>{editing ? "Edit photograph" : "Add photograph"}</h2>
      <fieldset disabled={busy || loading} className="flex flex-wrap items-end gap-5">
        <label className="grid gap-2 min-w-0">{editing ? "Replace image (optional)" : "Image"}
          <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required={!editing}/>
        </label>
        <label className="grid gap-2">Display order
          <input type="number" name="order" min="0" step="1" placeholder="Automatic" defaultValue={editing?.displayOrder}/>
        </label>
        <label className="flex items-center gap-2"><input type="checkbox" name="active" defaultChecked={editing?.isActive ?? true}/>Visible</label>
        <button className="bg-yellow-500 px-4 py-2 rounded" type="submit">{busy ? "Working..." : editing ? "Save changes" : "Upload"}</button>
        {editing && <button type="button" onClick={() => edit(null)}>Cancel</button>}
      </fieldset>
    </form>
    {notice && <p role="status">{notice}</p>}
    {error && <p role="alert">{error} <button disabled={busy} onClick={() => load()}>Retry</button></p>}
    {loading ? <p>Loading photographs…</p> : !error && !rows.length && <p>No homepage photographs yet. Upload your first public photograph above.</p>}
    <div className="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
      {rows.map(row => <article key={row.id} className="bg-gray-800 rounded-lg overflow-hidden">
        <img src={heroUrl(row.imageUrl)} alt={"Hero photograph " + row.id} className="homepage-library-preview w-full aspect-video object-contain"/>
        <div className="p-4 space-y-3">
          <p>Order {row.displayOrder} · {row.isActive ? "Visible" : "Hidden"}</p>
          <fieldset disabled={busy || loading} className="flex gap-4 flex-wrap">
            <button onClick={() => { edit(row); form.current?.scrollIntoView({block:"center"}) }}>Edit</button>
            <button onClick={() => change(() => axios.patch(endpoint + "/" + row.id + "/status", {}, config()), "Visibility updated.")}>{row.isActive ? "Hide" : "Show"}</button>
            <button className="text-red-700" onClick={() => {
              if (confirm("Permanently delete this photograph from the shared homepage collection?")) change(() => axios.delete(endpoint + "/" + row.id, config()), "Photograph deleted.", true)
            }}>Delete</button>
          </fieldset>
        </div>
      </article>)}
    </div>
    {pages > 1 && <nav className="flex gap-4">
      <button disabled={busy || loading || page <= 1} onClick={() => setPage(page-1)}>Previous</button>
      {page} / {pages}
      <button disabled={busy || loading || page >= pages} onClick={() => setPage(page+1)}>Next</button>
    </nav>}
  </div>
}
