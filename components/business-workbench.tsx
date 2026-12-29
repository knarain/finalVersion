"use client"

import {useCallback, useEffect, useState, useId, cloneElement} from "react"
import {backendBase} from "@/lib/backend-base"
import {adminToken} from "@/lib/admin-session"
import {useAccount} from "@/components/admin-shell"
import {IncludedServicesPicker} from "@/components/included-services-picker"
import "@/app/admin/business/business.css"

type Row = Record<string, any>
type View = "clients" | "events" | "documents" | "payments" | "settings"
type Milestone = {label:string;due_on:string;amount:string}
const api = backendBase + "/api/admin/business/"
const emptyClient = {name:"",email:"",phone:"",address:""}
const emptyEvent = {client_id:"",name:"",start_date:"",venue:"",services:"",deliverables:"",terms:"",agreed_amount:""}
const lines = (value:string) => value.split(/\r?\n/).map(v=>v.trim()).filter(Boolean)
const amount = (paise: number | string) => "INR " + new Intl.NumberFormat("en-IN",{minimumFractionDigits:2,maximumFractionDigits:2}).format(Number(paise)/100)

async function read(path:string) {
  const response=await fetch(api+path,{headers:{Authorization:"Bearer "+adminToken()},cache:"no-store"})
  const body=await response.json()
  if(!response.ok)throw new Error(body.message || "The private records could not be loaded. Retry.")
  return body.results
}

function Field({label,children}: {label:string;children:React.ReactNode}) {
  const id=useId()
  return <div className="business-field"><label htmlFor={id}>{label}</label>{cloneElement(children as React.ReactElement<{id?:string}>,{id})}</div>
}

export function BusinessWorkbench({initialView="clients"}:{initialView?:View}) {
  const {profile}=useAccount()
  const [view,setView]=useState<View>(initialView)
  const [caps,setCaps]=useState<Row>({})
  const [workspace,setWorkspace]=useState<Row>({collections:{}})
  const [loading,setLoading]=useState(true)
  const [busy,setBusy]=useState(false)
  const [error,setError]=useState("")
  const [page,setPage]=useState(1)
  const [mode,setMode]=useState("")
  const [selected,setSelected]=useState<Row|null>(null)
  const [document,setDocument]=useState<Row|null>(null)
  const [settings,setSettings]=useState<Row|null>(null)
  const [clientForm,setClientForm]=useState<Row>(emptyClient)
  const [eventForm,setEventForm]=useState<Row>(emptyEvent)
  const [milestones,setMilestones]=useState<Milestone[]>([])
  const [quoteForm,setQuoteForm]=useState<Row>({event_id:"",amount:"",services:"",deliverables:"",terms:""})
  const [confirmation,setConfirmation]=useState("")
  const [paymentForm,setPaymentForm]=useState<Row>({event_id:"",amount:"",paid_on:"",method:"bank_transfer",reference:"",purpose:"advance"})
  const [allocation,setAllocation]=useState<Row>({payment_id:"",invoice_id:"",amount:""})
  const [session,setSession]=useState<Row>({name:"",starts_at:"",ends_at:"",venue:""})
  const [albumIds,setAlbumIds]=useState("")
  const [balance,setBalance]=useState<Row|null>(null)
  const [logo,setLogo]=useState("")
  const can=(cap:string,action="read")=>caps[cap]?.[action]===true
  const rows=(name:string):Row[]=>workspace.collections?.[name]?.rows || []
  const clients=rows("clients"),events=rows("events"),documents=rows("documents"),payments=rows("payments")
  const labels:Record<View,string>={clients:"Clients",events:"Events",documents:"Business documents",payments:"Payments",settings:"Document settings"}
  const allowed=(name:View)=>can(name==="payments"?"finance":name)

  const load=useCallback(async()=>{
    setLoading(true)
    try {const [permissions,data]=await Promise.all([read("capabilities"),read("workspace?page="+page)]);setCaps(permissions);setWorkspace(data);setError("")}
    catch(e){setError(e instanceof Error?e.message:"Unable to load private records.")}
    finally{setLoading(false)}
  },[page])
  useEffect(()=>{const value=new URLSearchParams(location.search).get("view") as View;if(["clients","events","documents","payments","settings"].includes(value))setView(value)},[])
  useEffect(()=>{void load()},[load])
  useEffect(()=>{
    if(view!=="settings"||!can("settings"))return
    read("settings").then(setSettings).catch(e=>setError(e.message))
  },[view,caps.settings?.read])
  useEffect(()=>{
    if(caps.documents?.read!==true)return
    const id=Number(new URLSearchParams(location.search).get("document"))
    if(Number.isSafeInteger(id)&&id>0)openDocument(id).catch(e=>setError(e.message))
  },[caps.documents?.read])
  function navigate(next:View) {setView(next);setMode("");setDocument(null);setSelected(null);setBalance(null);setPage(1);const url=new URL(location.href);url.searchParams.set("view",next);url.searchParams.delete("document");history.replaceState(null,"",url)}
  async function write(method:string,path:string,body:Row) {
    const serialized=JSON.stringify(body)
    const digest=Array.from(new Uint8Array(await crypto.subtle.digest("SHA-256",new TextEncoder().encode(method+path+serialized)))).map(v=>v.toString(16).padStart(2,"0")).join("")
    const storage="rashmi-business-request:"+profile.id+":"+digest
    let key=sessionStorage.getItem(storage)
    if(!key){key=crypto.randomUUID();sessionStorage.setItem(storage,key)}
    const response=await fetch(api+path,{method,headers:{Authorization:"Bearer "+adminToken(),"Content-Type":"application/json","Idempotency-Key":key},body:serialized,signal:AbortSignal.timeout(60000)})
    const result=await response.json()
    if(!response.ok)throw new Error(result.message || "Save failed. Retry the same action.")
    return result.results
  }
  async function act(work:()=>Promise<void>) {
    if(busy)return
    setBusy(true);setError("")
    try {await work()}catch(e){setError(e instanceof Error?e.message:"Confirmation unavailable. Retry the same action; its request key is retained.")}
    finally{setBusy(false)}
  }
  async function openDocument(id:number){const data=await read("documents/"+id);setDocument(data);setMode("");setSelected(null);const url=new URL(location.href);url.searchParams.set("document",String(id));history.replaceState(null,"",url)}
  async function download(id:number){
    const response=await fetch(api+"documents/"+id+"/pdf",{headers:{Authorization:"Bearer "+adminToken()},cache:"no-store"})
    if(!response.ok){const body=await response.json();throw new Error(body.message || "The PDF is unavailable.")}
    if(!response.headers.get("Content-Type")?.includes("application/pdf"))throw new Error("The server did not return a PDF.")
    const url=URL.createObjectURL(await response.blob());const a=window.document.createElement("a");a.href=url;a.download=(document?.number || "Draft-"+id)+".pdf";window.document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),30000)
  }
  function editClient(row?:Row){setSelected(row||null);setClientForm(row?{...row}:emptyClient);setMode("client")}
  function editEvent(row?:Row){setSelected(row||null);setBalance(null);setMilestones((row?.schedule||[]).map((r:Row)=>({label:r.label,due_on:r.due_on,amount:(Number(r.amount_paise)/100).toFixed(2)})));setEventForm(row?{...row,services:(row.services||[]).join("\n"),deliverables:(row.deliverables||[]).join("\n")}:emptyEvent);setAlbumIds((row?.album_ids||[]).join(", "));setMode("event");if(row&&can("finance"))read("events/"+row.id+"/balance").then(setBalance).catch(e=>setError(e.message))}
  function chooseQuoteEvent(id:string){const row=events.find(r=>String(r.id)===id);setQuoteForm({event_id:id,amount:row?.agreed_amount||"",services:(row?.services||[]).join("\n"),deliverables:(row?.deliverables||[]).join("\n"),terms:row?.terms||""})}
  const input=(form:Row,set:(value:Row)=>void,key:string,type="text",required=false)=><input name={key} type={type} required={required} value={form[key]??""} onChange={e=>set({...form,[key]:e.target.value})}/>
  const area=(form:Row,set:(value:Row)=>void,key:string)=><textarea name={key} value={form[key]??""} onChange={e=>set({...form,[key]:e.target.value})}/>
  const eventSelect=(form:Row,set:(value:Row)=>void)=><select name="event_id" required value={form.event_id} onChange={e=>set({...form,event_id:e.target.value})}><option value="">Choose an event</option>{events.map(row=><option key={row.id} value={row.id}>{row.name} (#{row.id})</option>)}</select>

  return <section className="business" aria-labelledby="business-title">
    <header className="business-heading"><div><h1 id="business-title">{labels[view]}</h1><p>Private records for Rashmi Photography.</p></div><button type="button" disabled={busy||loading} onClick={()=>void load()}>Reload records</button></header>
    <nav className="business-tabs" aria-label="Business records">{(Object.keys(labels) as View[]).filter(allowed).map(name=><button type="button" key={name} aria-current={view===name?"page":undefined} onClick={()=>navigate(name)}>{labels[name]}</button>)}</nav>
    {error&&<p role="alert" className="business-message">{error}</p>}
    {busy&&<p role="status" className="business-message">Waiting for server confirmation…</p>}
    {loading?<div className="business-loading" role="status">Loading private records…</div>:!allowed(view)?<p className="business-empty">Your account does not have permission for this section.</p>:<>
      <div className="business-toolbar"><p>{view==="settings"?"Owner-controlled details are frozen when documents are issued.":"Select a record to view or update it."}</p><div className="business-actions">
        {view==="clients"&&can("clients","create")&&<button className="primary" type="button" onClick={()=>editClient()}>Add client</button>}
        {view==="events"&&can("events","create")&&<button className="primary" type="button" onClick={()=>editEvent()}>Add event</button>}
        {view==="documents"&&can("quotes","create")&&<button className="primary" type="button" onClick={()=>{setDocument(null);setMode("quote");setQuoteForm({event_id:"",amount:"",services:"",deliverables:"",terms:""})}}>Create quote</button>}
        {view==="payments"&&can("payments","create")&&<button className="primary" type="button" onClick={()=>setMode("payment")}>Record payment</button>}
      </div></div>
      <div className={view==="settings"?"":"business-columns"}>
      {view!=="settings"&&<div>
        {rows(view).length===0?<p className="business-empty">No {labels[view].toLowerCase()} on this page. Add the first record or choose another page.</p>:<table><caption>{labels[view]}</caption><thead><tr><th scope="col">Record</th><th scope="col">Details</th><th scope="col">Action</th></tr></thead><tbody>
          {rows(view).map(row=><tr key={row.id} aria-selected={selected?.id===row.id||document?.id===row.id}>
            <td data-label="Record">{row.name||row.number||`${row.kind||row.purpose} #${row.id}`}</td>
            <td data-label="Details">{view==="clients"?<>{row.email}<br/>{row.phone}</>:view==="events"?<>{row.start_date||"Date not set"}<br/>{row.venue}</>:view==="documents"?<><span className="business-status">{row.status}</span><br/>{row.amount&&"INR "+row.amount}{row.balance_due&&<p>Balance due: INR {row.balance_due}</p>}</>:<>INR {row.amount}<br/>Unallocated: INR {row.unallocated}</>}</td>
            <td data-label="Action"><div className="business-actions">
              {view==="clients"&&<button type="button" onClick={()=>editClient(row)}>Open</button>}
              {view==="events"&&<button type="button" onClick={()=>editEvent(row)}>Open</button>}
              {view==="documents"&&<button type="button" disabled={busy} onClick={()=>void act(()=>openDocument(row.id))}>View</button>}
              {view==="payments"&&<><button type="button" disabled={busy||!can("payments","create")} onClick={()=>{setAllocation({payment_id:row.id,invoice_id:"",amount:row.unallocated});setMode("allocate")}}>Allocate</button>{can("issue","create")&&<button type="button" disabled={busy} onClick={()=>void act(async()=>{const r=await write("POST","payments/"+row.id+"/receipt",{});navigate("documents");await load();await openDocument(r.id)})}>Issue receipt</button>}</>}
            </div></td>
          </tr>)}
        </tbody></table>}
        <nav className="business-pagination" aria-label="Record pages"><button type="button" disabled={page===1||busy} onClick={()=>setPage(v=>v-1)}>Previous</button><span>Page {page} of {workspace.collections?.[view]?.pages||1}</span><button type="button" disabled={page>=(workspace.collections?.[view]?.pages||1)||busy} onClick={()=>setPage(v=>v+1)}>Next</button></nav>
      </div>}
      <div>
      {mode==="client"&&<form className="business-form" onSubmit={e=>{e.preventDefault();void act(async()=>{await write(selected?"PUT":"POST","clients"+(selected?"/"+selected.id:""),clientForm);setMode("");await load()})}}>
        <fieldset disabled={busy||!can("clients",selected?"update":"create")}><legend>{selected?"Client record":"New client"}</legend><Field label="Client name (required)">{input(clientForm,setClientForm,"name","text",true)}</Field><Field label="Email">{input(clientForm,setClientForm,"email","email")}</Field><Field label="Phone">{input(clientForm,setClientForm,"phone","tel")}</Field><Field label="Address">{area(clientForm,setClientForm,"address")}</Field><button className="primary" type="submit" aria-busy={busy}>Save client</button></fieldset>
      </form>}
      {mode==="event"&&<>
        <form className="business-form" onSubmit={e=>{e.preventDefault();void act(async()=>{const body:Row={...eventForm,client_id:Number(eventForm.client_id),services:lines(eventForm.services),deliverables:lines(eventForm.deliverables)};if(can("finance"))body.schedule=milestones;else{delete body.agreed_amount;delete body.schedule}await write(selected?"PUT":"POST","events"+(selected?"/"+selected.id:""),body);setMode("");await load()})}}>
          <fieldset disabled={busy||!can("events",selected?"update":"create")}><legend>{selected?"Event record":"New event"}</legend>
          <Field label="Client (required)"><select name="client_id" required value={eventForm.client_id} onChange={e=>setEventForm({...eventForm,client_id:e.target.value})}><option value="">Choose client</option>{clients.map(r=><option value={r.id} key={r.id}>{r.name} (#{r.id})</option>)}</select></Field>
          <Field label="Event name (required)">{input(eventForm,setEventForm,"name","text",true)}</Field><Field label="Event date">{input(eventForm,setEventForm,"start_date","date")}</Field><Field label="Venue">{input(eventForm,setEventForm,"venue")}</Field>
          <IncludedServicesPicker value={eventForm.services} onChange={services=>setEventForm({...eventForm,services})} disabled={busy||!can("events",selected?"update":"create")}/><Field label="Deliverables, one per line">{area(eventForm,setEventForm,"deliverables")}</Field><Field label="Agreed terms">{area(eventForm,setEventForm,"terms")}</Field>
          {can("finance")&&<><Field label="Agreed package amount (INR)"><input name="agreed_amount" inputMode="decimal" required value={eventForm.agreed_amount} onChange={e=>setEventForm({...eventForm,agreed_amount:e.target.value})}/></Field><h3>Payment schedule</h3>{milestones.map((r,i)=><fieldset key={i}><Field label="Milestone"><input required value={r.label} onChange={e=>setMilestones(milestones.map((v,n)=>n===i?{...v,label:e.target.value}:v))}/></Field><Field label="Due date"><input required type="date" value={r.due_on} onChange={e=>setMilestones(milestones.map((v,n)=>n===i?{...v,due_on:e.target.value}:v))}/></Field><Field label="Amount (INR)"><input required inputMode="decimal" value={r.amount} onChange={e=>setMilestones(milestones.map((v,n)=>n===i?{...v,amount:e.target.value}:v))}/></Field><button type="button" onClick={()=>setMilestones(milestones.filter((_,n)=>n!==i))}>Remove milestone</button></fieldset>)}<button type="button" onClick={()=>setMilestones([...milestones,{label:"",due_on:"",amount:""}])}>Add milestone</button></>}
          <button className="primary" type="submit" aria-busy={busy}>Save event</button></fieldset>
        </form>
        {balance&&<p className="business-note">Received: INR {balance.received}. Balance due: INR {balance.balance_due}. Unallocated: INR {balance.unallocated}.</p>}
        {selected&&<>
          <form className="business-form" onSubmit={e=>{e.preventDefault();void act(async()=>{await write("PUT","events/"+selected.id+"/albums",{version:selected.version,album_ids:albumIds.split(",").map(v=>v.trim()).filter(Boolean).map(Number)});await load();setMode("");setSelected(null)})}}><fieldset disabled={busy||!can("events","update")}><legend>Existing album links</legend><Field label="Existing album IDs, separated by commas"><input value={albumIds} onChange={e=>setAlbumIds(e.target.value)}/></Field><p className="business-note">Links preserve album IDs, guest access and QR codes.</p><button type="submit">Save album links</button></fieldset></form>
          <h3>Event sessions</h3>{selected.sessions?.map((r:Row)=><p key={r.id}>{r.name}: {r.starts_at} to {r.ends_at}</p>)}
          <form className="business-form" onSubmit={e=>{e.preventDefault();void act(async()=>{const entry={...session,starts_at:session.starts_at.replace("T"," ")+":00",ends_at:session.ends_at.replace("T"," ")+":00"};await write("PUT","events/"+selected.id+"/sessions",{version:selected.version,sessions:[...(selected.sessions||[]),entry]});setMode("");await load()})}}><fieldset disabled={busy||!can("events","update")}><legend>Add event session</legend><Field label="Session name (required)">{input(session,setSession,"name","text",true)}</Field><Field label="Starts at (required)">{input(session,setSession,"starts_at","datetime-local",true)}</Field><Field label="Ends at (required)">{input(session,setSession,"ends_at","datetime-local",true)}</Field><Field label="Session venue">{input(session,setSession,"venue")}</Field><button type="submit">Save session</button></fieldset></form>
        </>}
      </>}
      {mode==="quote"&&<form className="business-form" onSubmit={e=>{e.preventDefault();void act(async()=>{const body={...quoteForm,event_id:Number(quoteForm.event_id),services:lines(quoteForm.services),deliverables:lines(quoteForm.deliverables),schedule:[]};const edit=document?.status==="draft"&&document.kind==="quote";const r=await write(edit?"PUT":"POST",edit?"documents/"+document.id:"quotes",edit?{...body,version:document.version}:body);await load();await openDocument(r.id)})}}>
        <fieldset disabled={busy}><legend>Quote draft</legend><Field label="Event (required)"><select required value={quoteForm.event_id} onChange={e=>chooseQuoteEvent(e.target.value)}><option value="">Choose event</option>{events.map(r=><option key={r.id} value={r.id}>{r.name} (#{r.id})</option>)}</select></Field><Field label="Total package amount (INR, required)"><input required inputMode="decimal" value={quoteForm.amount} onChange={e=>setQuoteForm({...quoteForm,amount:e.target.value})}/></Field><IncludedServicesPicker value={quoteForm.services} onChange={services=>setQuoteForm({...quoteForm,services})} disabled={busy}/><Field label="Deliverables, without prices">{area(quoteForm,setQuoteForm,"deliverables")}</Field><Field label="Terms">{area(quoteForm,setQuoteForm,"terms")}</Field><button className="primary" type="submit" aria-busy={busy}>Save quote draft</button></fieldset>
      </form>}
      {mode==="payment"&&<form className="business-form" onSubmit={e=>{e.preventDefault();void act(async()=>{await write("POST","payments",{...paymentForm,event_id:Number(paymentForm.event_id)});setMode("");await load()})}}><fieldset disabled={busy}><legend>Record confirmed payment</legend><Field label="Event (required)">{eventSelect(paymentForm,setPaymentForm)}</Field><Field label="Amount received (INR, required)"><input required inputMode="decimal" value={paymentForm.amount} onChange={e=>setPaymentForm({...paymentForm,amount:e.target.value})}/></Field><Field label="Payment date (required)">{input(paymentForm,setPaymentForm,"paid_on","date",true)}</Field><Field label="Method"><select value={paymentForm.method} onChange={e=>setPaymentForm({...paymentForm,method:e.target.value})}>{["bank_transfer","upi","cash","card","cheque"].map(v=><option key={v} value={v}>{v.replace("_"," ")}</option>)}</select></Field><Field label="Payment reference"><input required={paymentForm.method!=="cash"} value={paymentForm.reference} onChange={e=>setPaymentForm({...paymentForm,reference:e.target.value})}/></Field><Field label="Purpose"><select value={paymentForm.purpose} onChange={e=>setPaymentForm({...paymentForm,purpose:e.target.value})}>{["advance","instalment","balance"].map(v=><option key={v}>{v}</option>)}</select></Field><p className="business-note">Record only a payment you have confirmed. An advance is recorded once, then allocated to an invoice.</p><button className="primary" type="submit" aria-busy={busy}>Record payment</button></fieldset></form>}
      {mode==="allocate"&&<form className="business-form" onSubmit={e=>{e.preventDefault();void act(async()=>{await write("POST","payments/"+allocation.payment_id+"/allocate",{invoice_id:Number(allocation.invoice_id),amount:allocation.amount});setMode("");await load()})}}><fieldset disabled={busy}><legend>Allocate payment #{allocation.payment_id}</legend><Field label="Issued invoice (required)"><select required value={allocation.invoice_id} onChange={e=>setAllocation({...allocation,invoice_id:e.target.value})}><option value="">Choose invoice</option>{documents.filter(r=>r.kind==="invoice"&&r.status==="issued").map(r=><option key={r.id} value={r.id}>{r.number}</option>)}</select></Field><Field label="Amount to allocate (INR)"><input required inputMode="decimal" value={allocation.amount} onChange={e=>setAllocation({...allocation,amount:e.target.value})}/></Field><button className="primary" type="submit">Save allocation</button></fieldset></form>}
      {view==="settings"&&settings&&<>
        <form className="business-form" onSubmit={e=>{e.preventDefault();void act(async()=>{await write("PUT","settings",{...settings.business,version:settings.version,next_numbers:Object.fromEntries(Object.entries(settings.next_numbers).map(([k,v])=>[k,Number(v)]))});setSettings(await read("settings"))})}}><fieldset disabled={busy}><legend>Business documents</legend>
          {[["name","Business name"],["tagline","Tagline"],["website","Website"],["phone","Phone"],["address","Address"],["terms","Default terms"],["payment_details","Verified bank / UPI details"]].map(([key,label])=><Field key={key} label={label}>{["address","terms","payment_details"].includes(key)?<textarea value={settings.business[key]} onChange={e=>setSettings({...settings,business:{...settings.business,[key]:e.target.value}})}/>:<input required={["name","phone"].includes(key)} value={settings.business[key]} onChange={e=>setSettings({...settings,business:{...settings.business,[key]:e.target.value}})}/>}</Field>)}
          <label className="business-check"><input type="checkbox" checked={settings.business.payment_verified} onChange={e=>setSettings({...settings,business:{...settings.business,payment_verified:e.target.checked}})}/>I have verified these payment details</label>
          <Field label="Document and tax configuration"><select value={settings.business.tax_mode} onChange={e=>setSettings({...settings,business:{...settings.business,tax_mode:e.target.value}})}><option value="unconfigured">Unconfigured, invoice issuance blocked</option><option value="non_tax">Confirmed commercial non-tax invoice</option></select></Field><p className="business-note">No GST number, rate or tax treatment is assumed. GST tax invoices need separately verified requirements.</p>
          {(["quote","invoice","receipt"] as const).map(kind=><fieldset key={kind}><legend>{kind[0].toUpperCase()+kind.slice(1)} numbering</legend><Field label="Prefix"><input required value={settings.business.prefixes[kind]} onChange={e=>setSettings({...settings,business:{...settings.business,prefixes:{...settings.business.prefixes,[kind]:e.target.value}}})}/></Field><Field label="Next number"><input type="number" min={1} step={1} required value={settings.next_numbers[kind]} onChange={e=>setSettings({...settings,next_numbers:{...settings.next_numbers,[kind]:e.target.value}})}/></Field></fieldset>)}
          <label className="business-check"><input type="checkbox" checked={settings.business.numbering_verified===true} onChange={e=>setSettings({...settings,business:{...settings.business,numbering_verified:e.target.checked}})}/>I verified prefixes and next numbers against existing documents</label>
          <button className="primary" type="submit" aria-busy={busy}>Save document settings</button></fieldset></form>
          <form className="business-form" onSubmit={e=>{e.preventDefault();void act(async()=>{if(!logo)throw new Error("Choose a PNG or JPEG logo first.");await write("POST","logo",{image:logo});setLogo("");setSettings(await read("settings"))})}}><fieldset disabled={busy}><legend>Letterhead logo</legend>{settings.logo_data&&<img src={settings.logo_data} alt="Current business logo" width={96} height={64}/>}<Field label="PNG or JPEG logo, up to 2 MB"><input type="file" accept="image/png,image/jpeg" onChange={e=>{const file=e.target.files?.[0];if(!file)return;if(file.size>2097152){setError("Choose a logo smaller than 2 MB.");return}const reader=new FileReader();reader.onload=()=>setLogo(String(reader.result));reader.readAsDataURL(file)}}/></Field><button type="submit">Upload logo version</button></fieldset></form>
      </>}
      {document&&mode!=="quote"&&<>
        <div className="business-actions">
          <button type="button" disabled={busy} onClick={()=>void act(()=>download(document.id))}>Download PDF</button>
          {document.status==="draft"&&can("issue","create")&&<button className="primary" type="button" disabled={busy} onClick={()=>{if(confirm("Issue this document? Its contents and PDF will be frozen."))void act(async()=>{await write("POST","documents/"+document.id+"/issue",{version:document.version});await load();await openDocument(document.id)})}}>Issue document</button>}
          {document.kind==="quote"&&document.status==="draft"&&can("quotes","update")&&<button type="button" disabled={busy} onClick={()=>{const p=document.draft;setQuoteForm({event_id:document.event_id,amount:(Number(document.total_paise)/100).toFixed(2),services:p.services.join("\n"),deliverables:p.deliverables.join("\n"),terms:p.terms});setMode("quote")}}>Edit draft</button>}
          {document.kind==="quote"&&document.status!=="draft"&&can("quotes","create")&&<button type="button" disabled={busy} onClick={()=>void act(async()=>{const r=await write("POST","quotes",{event_id:document.event_id,revision_of:document.id});await load();await openDocument(r.id)})}>New quote version</button>}
          {document.kind==="quote"&&document.status==="accepted"&&can("issue","create")&&<button type="button" disabled={busy} onClick={()=>void act(async()=>{const r=await write("POST","invoices",{event_id:document.event_id,quote_id:document.id});await load();await openDocument(r.id)})}>Create invoice draft</button>}
        </div>
        {document.kind==="quote"&&document.status==="issued"&&can("quotes","update")&&<form className="business-form" onSubmit={e=>{e.preventDefault();void act(async()=>{await write("POST","documents/"+document.id+"/accept",{confirmation});await load();await openDocument(document.id)})}}><Field label="Client acceptance confirmation (required)"><input required value={confirmation} onChange={e=>setConfirmation(e.target.value)}/></Field><button type="submit" disabled={busy}>Record acceptance</button></form>}
        <DocumentPreview document={document}/>
        <h3>Document history</h3>{document.history.map((r:Row,i:number)=><p key={i}>{r.action} on {r.created_at}</p>)}
      </>}
      {!mode&&!document&&view!=="settings"&&<p className="business-empty">Open a record or add one to begin.</p>}
      </div></div>
    </>}
  </section>
}

function DocumentPreview({document}:{document:Row}) {
  const s=document.snapshot,b=s.business,p=s.package
  return <article className="business-letterhead" aria-label="A4 document preview">
    <header><div><p>{b.name}</p><p>{b.tagline}</p><p>{b.address}</p><p>{b.phone}</p><p>{b.website}</p></div>{document.logo_data&&<img src={document.logo_data} alt="Business logo" width={96} height={64}/>}</header>
    <h2>{document.kind==="quote"?"Photography quote":document.kind==="receipt"?"Payment receipt":b.invoice_type==="commercial_non_tax"?"Commercial invoice":"Invoice draft"}</h2>
    <p>{document.number||"Draft, not issued"}</p><p>Prepared for {s.client.name}</p><p>{s.client.address}</p><p>{s.event.name}</p><p>{s.event.start_date}</p><p>{s.event.venue}</p>
    {document.kind!=="receipt"?<>{p.services.length>0&&<><h3>Included services</h3><ul>{p.services.map((v:string,i:number)=><li key={i}>{v}</li>)}</ul></>}{p.deliverables.length>0&&<><h3>Deliverables</h3><ul>{p.deliverables.map((v:string,i:number)=><li key={i}>{v}</li>)}</ul></>}{s.sessions.length>0&&<><h3>Event sessions</h3>{s.sessions.map((r:Row,i:number)=><p key={i}>{r.name}: {r.starts_at} to {r.ends_at}, {r.venue}</p>)}</>}</>:<><h3>Payment recorded</h3><p>{s.payment.paid_on}</p><p>{s.payment.method.replace("_"," ")}</p><p>{s.payment.reference}</p></>}
    <section className="business-total"><p>{document.kind==="receipt"?"Amount received":"Total package amount"}</p><strong>{amount(s.total_paise)}</strong></section>
    {document.kind==="invoice"&&<p>Balance at issue: {amount(s.balance_at_issue_paise)}. Later allocations are recorded in the private ledger.</p>}
    {p.schedule.length>0&&<><h3>Payment milestones</h3>{p.schedule.map((r:Row,i:number)=><p key={i}>{r.label}: {r.due_on}</p>)}</>}
    {p.terms&&<><h3>Agreed terms</h3><p className="business-terms">{p.terms}</p></>}
    {b.payment_verified&&b.payment_details&&<><h3>Payment details</h3><p className="business-terms">{b.payment_details}</p></>}
    <p className="business-note">{document.kind==="invoice"?"Commercial invoice, not a tax invoice. No GST calculation is included.":document.kind==="receipt"?"Payment acknowledgement, not a tax invoice.":b.tax_mode==="unconfigured"?"Tax treatment pending verified business details.":"No GST calculation is included."}</p>
  </article>
}
