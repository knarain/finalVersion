"use client"
import {useEffect,useState,type FormEvent} from "react"
import axios from "axios"
import {albumPromotion,defaultAlbumPromotion} from "@/lib/album-promotion"
import {adminApi} from "./admin-shell"
import {adminToken} from "@/lib/admin-session"

export function GallerySettings() {
  const [size,setSize]=useState(12),[revision,setRevision]=useState(0)
  const [promotion,setPromotion]=useState(defaultAlbumPromotion),[promotionEditable,setPromotionEditable]=useState(false)
  const [loaded,setLoaded]=useState(false),[busy,setBusy]=useState(false)
  const [error,setError]=useState(""),[notice,setNotice]=useState("")
  const config=()=>({headers:{Authorization:"Bearer "+adminToken()},withCredentials:true})
  async function load(){
    setBusy(true);setError("")
    try{const {data}=await axios.get(adminApi+"/gallery-preferences",config());setSize(data.results.pageSize);setRevision(data.results.revision);setPromotion(albumPromotion(data.results.promotion));setPromotionEditable(data.results.promotionEditable===true);setLoaded(true)}
    catch{setError("Gallery preferences are unavailable. Check the backend module, migration and album permissions.")}
    finally{setBusy(false)}
  }
  useEffect(()=>{void load()},[])
  async function save(event:FormEvent){
    event.preventDefault();setBusy(true);setError("");setNotice("")
    try{const {data}=await axios.put(adminApi+"/gallery-preferences",{pageSize:size,revision,...(promotionEditable?{promotion}:{})},config());setRevision(data.results.revision);setNotice("Saved. Album pages use this value on their next visit or refresh.")}
    catch(error){setError(axios.isAxiosError(error)?error.response?.data?.message||"Could not save gallery preferences.":"Could not save gallery preferences.")}
    finally{setBusy(false)}
  }
  return <form onSubmit={save}>
    <p>Set the number of photographs shown per page in public and password-protected album viewers. Guest sorting applies across the entire album.</p>
    {error&&<p role="alert">{error}</p>}{notice&&<p role="status">{notice}</p>}
    <label>Photos per page<input type="number" min="1" max="100" step="1" required value={size} disabled={busy||!loaded} onChange={event=>setSize(Number(event.target.value))}/></label>
    <p>Choose 1 to 100. The default is 12; smaller pages load faster on mobile.</p>
    <h3>Album enquiry banner</h3>
    <p>Shown on every album, including the sign-in screen. Changes apply on the next visit or refresh.</p>
    {!promotionEditable&&loaded&&<p role="status">Install the album promotion migration to edit the banner.</p>}
    <fieldset disabled={busy||!loaded||!promotionEditable}>
      <label><span><input type="checkbox" checked={promotion.enabled} onChange={event=>setPromotion({...promotion,enabled:event.target.checked})}/> Show enquiry banner</span></label>
      <label>Banner message<input maxLength={160} required value={promotion.message} onChange={event=>setPromotion({...promotion,message:event.target.value})}/></label>
      <label>Enquiry phone number<input type="tel" required maxLength={30} value={promotion.phone} onChange={event=>setPromotion({...promotion,phone:event.target.value})}/></label>
    </fieldset>
    <div className="account-actions"><button type="button" disabled={busy} onClick={load}>Reload settings</button><button className="primary" disabled={busy||!loaded}>{busy?"Saving...":"Save gallery settings"}</button></div>
  </form>
}
