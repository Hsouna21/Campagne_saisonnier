/* Connecte la page publique à l'API PHP. Le compte et son identité viennent de la session PHP. */
(() => {
  const endpoint = "../backend/index.php?route=";
  const $id = id => document.getElementById(id);
  let authUser=null;
  const escHtml = value => String(value ?? "").replace(/[&<>\"]/g, c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;"}[c]));
  const request = async (route, method = "GET", data) => {
    const response = await fetch(endpoint + route, {
      method, credentials: "same-origin",
      headers: data ? {"Content-Type":"application/json"} : {},
      body: data ? JSON.stringify(data) : undefined
    });
    const result = await response.json();
    if (!response.ok) throw new Error(result.erreur || "La requête a échoué.");
    return result;
  };
  const campaignRows = rows => rows.map(c => ({
    id:+c.id, titre:c.titre, produit:c.produit, ferme:c.ferme,
    total:+c.quantite_totale, u:c.unite, prix:+c.prix_unitaire,
    limite:c.date_limite, recolte:c.date_recolte, relais:c.point_relais,
    reserved:+c.reserve, waitlist_count:+c.waitlist_count, waitlist_quantity:+c.waitlist_quantity, annulee:c.statut === "Annulée"
  }));
  const pollNotifications=async()=>{if(!authUser)return;try{const notices=await request("mes-notifications");if(notices.length){notices.forEach(n=>toast(n.message));await window.render();}}catch{}};
  const syncAuthButton=()=>{$id("authButton").textContent=authUser?`${authUser.prenom} ${authUser.nom}`:"Connexion";};
  const showAuth=()=>{
    document.getElementById("front-auth-panel")?.remove();
    const panel=document.createElement("div");panel.id="front-auth-panel";panel.style="position:fixed;inset:0;background:#14281d99;display:grid;place-items:center;z-index:9999;padding:20px";
    if(authUser){panel.innerHTML=`<div style="background:#fff;padding:28px;border-radius:20px;width:min(420px,94vw)"><h2>Mon compte</h2><p>${authUser.prenom} ${authUser.nom} · ${authUser.email}</p><button class="btn" id="front-logout">Se déconnecter</button> <button class="btn ghost" id="front-auth-close">Fermer</button></div>`;}
    else{panel.innerHTML=`<form id="front-auth-form" style="background:#fff;padding:28px;border-radius:20px;width:min(420px,94vw)"><h2 id="front-auth-title">Connexion</h2><div id="front-register-fields" hidden><label>Nom<input name="nom" autocomplete="family-name"></label><label>Prénom<input name="prenom" autocomplete="given-name"></label></div><label>Email<input name="email" type="email" required autocomplete="email"></label><label>Mot de passe<input name="password" type="password" required minlength="8" autocomplete="current-password"></label><p class="err" id="front-auth-error"></p><button class="btn" type="submit" id="front-auth-submit">Se connecter</button> <button type="button" class="btn ghost" id="front-auth-toggle">Créer un compte</button> <button type="button" class="btn ghost" id="front-auth-close">Fermer</button></form>`;}
    document.body.append(panel);
    $id("front-auth-close").onclick=()=>panel.remove();
    if(authUser){$id("front-logout").onclick=async()=>{try{await request("auth/logout","POST");authUser=null;syncAuthButton();panel.remove();await window.render();}catch(e){toast(e.message);}};return;}
    let registering=false;
    $id("front-auth-toggle").onclick=()=>{registering=!registering;$id("front-register-fields").hidden=!registering;$id("front-auth-title").textContent=registering?"Créer un compte":"Connexion";$id("front-auth-submit").textContent=registering?"Créer mon compte":"Se connecter";$id("front-auth-toggle").textContent=registering?"J’ai déjà un compte":"Créer un compte";};
    $id("front-auth-form").onsubmit=async event=>{event.preventDefault();const form=event.currentTarget,body={email:form.email.value,password:form.password.value};if(registering){body.nom=form.nom.value;body.prenom=form.prenom.value;}
      try{await request(registering?"auth/register":"auth/login","POST",body);authUser=await request("auth/me");syncAuthButton();panel.remove();toast(registering?"Compte créé":"Connexion réussie");await window.render();await pollNotifications();}
      catch(e){$id("front-auth-error").textContent=e.message;}
    };
  };
  const refresh = async () => {
    const rows = await request("campagnes");
    db.c = campaignRows(rows);
    const relay=$id("rel"), selectedRelay=relay.value;
    relay.innerHTML='<option value="">Tous les points relais</option>';
    [...new Set(db.c.map(c=>c.relais))].forEach(name=>relay.add(new Option(name,name)));
    relay.value=selectedRelay;
    try {
      const mine = await request("mes-participations");
      me = authUser ? `${authUser.prenom} ${authUser.nom}` : "Mon compte";
      db.p = mine.filter(p=>db.c.some(c=>c.id===+p.campagne)).map(p => ({id:+p.id,cid:+p.campagne,nom:me,qte:+p.quantite,date:p.date,statut:p.statut,queue_position:+p.queue_position||null,confirmed_at:p.confirmed_at}));
    } catch (error) {
      db.p = [];
      me = "";
      if (error.message !== "Connexion requise.") throw error;
    }
    // Le endpoint public fournit le total réservé; des lignes de calcul gardent
    // l'affichage de progression correct sans les montrer dans "Mes participations".
    for (const c of db.c) {
      const mineQty=db.p.filter(p=>p.cid===c.id&&p.statut!=="Annulée").reduce((sum,p)=>sum+p.qte,0);
      const otherQty=Math.max(0,c.reserved-mineQty);
      if(otherQty)db.p.push({id:-c.id,cid:c.id,nom:"__autres__",qte:otherQty,statut:"Confirmée"});
    }
  };
  const originalRender = window.render;
  window.render = async () => {
    try {
      await refresh(); originalRender();
      for(const card of $id("grid").querySelectorAll(".card")){
        const button=card.querySelector('button[onclick^="openM("]'),match=button?.getAttribute("onclick")?.match(/openM\((\d+)/);if(!button||!match)continue;
        const campaign=db.c.find(c=>c.id===+match[1]);if(!campaign)continue;
        const mine=db.p.find(p=>p.id>0&&p.cid===campaign.id&&p.nom===me&&["En attente","Confirmée","En liste d'attente"].includes(p.statut));
        if(mine){button.disabled=true;button.textContent=mine.statut==="En liste d'attente"?"Déjà en liste d'attente":"Déjà participant";}
        else if(campaign.reserved>=campaign.total&&new Date().toISOString().slice(0,10)<=campaign.limite){button.disabled=false;button.textContent="Rejoindre la liste d'attente";}
      }
    }
    catch (e) { $id("grid").innerHTML = `<p class="empty">${escHtml(e.message)}</p>`; }
  };
  window.openM = (campaignId, participationId) => {
    if (!authUser) { showAuth(); toast("Connectez-vous pour participer à une campagne."); return; }
    const c = db.c.find(x => x.id == campaignId);
    const p = participationId && db.p.find(x => x.id == participationId);
    if (!c) return;
    cur = {c,p,max:c.total};
    $id("mt").textContent=c.titre;
    const available=Math.max(0,c.total-(c.reserved||0));
    $id("ms").textContent=available?`Il reste ${available} ${c.u}. Si la quantité demandée dépasse ce stock, votre demande rejoindra la liste d'attente · ${c.prix} DT/${c.u}`:`Campagne complète : votre demande rejoindra la liste d'attente · ${c.prix} DT/${c.u}`;
    $id("nom").value="Compte connecté"; $id("nom").disabled=true;
    $id("qte").value=p?p.qte:1; $id("qte").max=cur.max; $id("un").textContent=c.u;
    $id("err").textContent="";$id("m").querySelector(".row .btn:last-child").textContent=available?"Confirmer ma part":"Rejoindre la liste d'attente";calc();$id("m").showModal();
  };
  window.ok = async () => {
    const qty=+$id("qte").value;
    if (!Number.isInteger(qty)||qty<1) { $id("err").textContent="Saisissez une quantité entière d’au moins 1."; return; }
    if (qty>cur.max) { $id("err").textContent=`Il ne reste que ${cur.max} ${cur.c.u}.`; return; }
    try {
      const result=await request(cur.p ? `mes-participations/${cur.p.id}` : "mes-participations", cur.p ? "PUT":"POST", cur.p ? {quantite:qty}:{campagne:cur.c.id,quantite:qty});
      $id("m").close(); toast(result.statut==="En liste d'attente"?"Demande ajoutée à la liste d'attente":cur.p?"Participation modifiée":"Participation enregistrée"); await window.render();
    } catch(e) { $id("err").textContent=e.message; }
  };
  window.cancel = async id => {
    if (!confirm("Annuler cette participation ?")) return;
    try { await request(`mes-participations/${id}`,"DELETE"); toast("Participation annulée"); await window.render(); }
    catch(e) { toast(e.message); }
  };
  $id("q").oninput=$id("rel").onchange=()=>window.render();
  $id("authButton").onclick=showAuth;
  (async()=>{try{authUser=await request("auth/me");}catch{authUser=null;}syncAuthButton();await window.render();await pollNotifications();})();
  setInterval(pollNotifications,15000);
})();
