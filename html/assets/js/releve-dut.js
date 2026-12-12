/* Module par Seb. L. */
class releveDUT extends HTMLElement {
	constructor() {
		super();
		/* attachShadow pose this.shadowRoot nativement (accessible en lecture
		   seule : ne pas y affecter de valeur) */
		this.attachShadow({ mode: 'open' });

		/* Template du module */
		this.shadowRoot.innerHTML = this.template();

		/* Style du module */
		const cssV = window.releveDutCssV ? "?v=" + window.releveDutCssV : "";	/* Versionnage optionnel (passerelle) ; vide sous Scodoc */
		const styles = document.createElement('link');
		styles.setAttribute('rel', 'stylesheet');
		if (location.href.split("/")[3] == "ScoDoc") {
			styles.setAttribute('href', '/ScoDoc/static/css/releve-dut.css' + cssV);	// Scodoc
		} else {
			styles.setAttribute('href', '/assets/styles/releve-dut.css' + cssV);		// Passerelle
		}
		this.shadowRoot.appendChild(styles);
	}

	/****************************************/
	/* Réduction / ouverture des blocs      */
	/****************************************/
	/* Clic sur l'en-tête d'une UE : réduit ou déploie les modules qui suivent */
	openClose() {
		this.classList.toggle("ferme");
		let element = this;
		while(element.nextElementSibling && element.nextElementSibling.classList.contains("moduleWrap")) {
			element = element.nextElementSibling;
			element.classList.toggle("hide");
		}
	}

	/* Clic sur l'en-tête d'un module : réduit ou déploie ses évaluations.
	   Les évaluations sont des frères de l'en-tête (pas des enfants) : un clic
	   sur une évaluation ne réduit donc jamais le module. */
	moduleOnOff() {
		this.parentElement.classList.toggle("moduleOnOff");
	}

	/* Bouton « Montrer les évaluations sans note » */
	ShowEmpty() {
		this.closest("main").classList.toggle("ShowEmpty");
	}

	/* Bouton « Liste » de l'en-tête de section : réduit toutes les
	   évaluations d'un coup (les en-têtes de modules restent visibles) */
	listeOnOff() {
		this.parentElement.parentElement.classList.toggle("listeOff");
	}

	/****************************************/
	/* Histogramme                          */
	/* Passerelle uniquement : le composant doit recevoir l'attribut
	   "semestre-id" (sous Scodoc, aucun bouton n'est rendu).
	   Seule la moyenne du semestre est_histogramée côté serveur
	   (moy_gen de formsemestre/<id>/resultats) : les bulletins DUT
	   n'exposent pas les identifiants UE / module nécessaires
	   aux histogrammes par niveau. */

	/* Bouton d'histogramme posé dans le bloc semestre */
	boutonHistogrammeNiveau() {
		if(!this.getAttribute("semestre-id") || !config.histogramme) {
			return "";
		}
		return `
			<button type=button class=btn_histogramme_niveau aria-label="Afficher la répartition de la promotion — moyenne du semestre">
				<svg pathLength="100" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20v-6M6 20V10M18 20V4"/></svg>
			</button>`;
	}

	clicHistogrammeNiveau(ev) {
		/* this = le bouton (liaison d'écouteur directe) */
		ev.stopPropagation();	/* ne pas déclencher la réduction du bloc UE / module */
		this.getRootNode().host.afficherHistogrammeNiveau(this);
	}

	afficherHistogrammeNiveau(bouton) {
		let composant = bouton.getRootNode().host;
		let titre = "Moyenne du semestre — promotion";

		/* La fenêtre s'ouvre immédiatement : côté serveur, l'appel
		   (bulletin + resultats) prend une à deux secondes. */
		let boite = composant.ouvrirHistogramme(
			"<p class=histo_vide>Chargement de la répartition de la promotion …</p>",
			`Histogramme — ${titre}`
		);

		composant._histosSemestre().then(histos=>{
			if(!boite.isConnected) { return; }		/* fenêtre fermée entre-temps */
			let donnee = histos.semestre;
			let maNote = composant.moyennePersoSemestre();
			let piedNote = (donnee && !Array.isArray(donnee))
				? `D'après les moyennes officielles Scodoc — ${donnee.n} étudiant${donnee.n > 1 ? "s" : ""}`
				  + (maNote !== null ? ` · Votre moyenne&nbsp;: <b>${maNote.toFixed(2)}</b>` : "")
				: "";
			boite.querySelector(".histo_carte").innerHTML = composant.construireHistogramme(donnee, maNote, titre, piedNote);
		}).catch(()=>{
			if(!boite.isConnected) { return; }
			boite.querySelector(".histo_carte").innerHTML = "<p class=histo_vide>Les données de la promotion ne sont pas disponibles pour le moment.</p>";
		});
	}

	/* Répartition de la promotion pour tout le semestre : une seule requête
	   groupée (côté serveur : bulletin + resultats), mémorisée pour le
	   composant. En cas d'échec, la promesse est vidée pour réessayer au
	   clic suivant. */
	_histosSemestre() {
		if(!this._promesseHistos) {
			/* nip de l'étudiant consulté (personnels) ; les étudiants peuvent
			   passer le leur, le serveur vérifie que c'est bien le leur */
			let nip = this._donneesReleve?.etudiant?.code_nip;
			this._promesseHistos = fetch("services/data.php?q=histosSemestre&semestre=" + this.getAttribute("semestre-id") + (nip ? "&etudiant=" + encodeURIComponent(nip) : ""))
				.then(r=>{
					if(!r.ok) { throw new Error("HTTP " + r.status); }
					return r.json();
				})
				.then(donnees=>{
					if(donnees.erreur) { throw new Error(donnees.erreur); }
					return donnees;
				})
				.catch(erreur=>{
					this._promesseHistos = null;
					throw erreur;
				});
		}
		return this._promesseHistos;
	}

	/* Moyenne personnelle de l'étudiant au semestre : fournie directement
	   par le bulletin (data.note.value) */
	moyennePersoSemestre() {
		let v = Number(this._donneesReleve?.note?.value);
		return isFinite(v) ? v : null;
	}

	/* Construction du contenu de la carte d'histogramme (moyenne du semestre) */
	construireHistogramme(donnee, noteFocus, titre, piedNote) {
		if(!donnee) {
			return "<p class=histo_vide>Aucune donnée disponible pour ce niveau.</p>";
		}
		if(Array.isArray(donnee) && donnee[0] === "too low") {
			return "<p class=histo_vide>Pas assez d'étudiants pour afficher les données.</p>";
		}
		let noteMoi = (noteFocus === null || noteFocus === undefined || !isFinite(noteFocus)) ? null : Math.floor(noteFocus);
		return `
			<div class=histo_entete><p>${titre}</p><span>Échap ou clic pour fermer</span></div>
			<div class=histo_graph>${this.barresHistogramme(donnee.buckets, noteMoi)}</div>
			${piedNote ? `<p class=histo_note>${piedNote}</p>` : ""}`;
	}

	/* Les 21 barres de l'histogramme */
	barresHistogramme(bucket, noteFocus) {
		let bucketMax = Math.max(...bucket);
		let graph = "";
		bucket.forEach((nb, index)=>{
			graph += `<div class=histo_max title="Note ${index} : ${nb} étudiant${nb > 1 ? "s" : ""}">
				<div class="histo_visu${(noteFocus==index)?" focus":""}" style=height:${nb/bucketMax*100}%>
					<div class=histo_value>${nb || ""}</div>
					<div class=histo_index>${index}</div>
				</div>
			</div>`;
		})
		return graph;
	}

	/* Fenêtre modale de l'histogramme (injectée dans document.body, hors shadow DOM) */
	ouvrirHistogramme(contenu, etiquette) {
		this.styleHistogramme();
		let histogramme = document.createElement("div");
		histogramme.className = "histogramme";
		histogramme.innerHTML = `<div class=histo_carte>${contenu}</div>`;
		histogramme.setAttribute("role", "dialog");
		histogramme.setAttribute("aria-label", etiquette + " (Échap ou clic pour fermer)");
		histogramme.tabIndex = -1;

		function fermerHistogramme() {
			histogramme.remove();
			document.removeEventListener("keydown", surTouche);
		}
		function surTouche(ev) {
			if (ev.key === "Escape") {
				fermerHistogramme();
			}
		}
		histogramme.addEventListener("click", fermerHistogramme);
		document.addEventListener("keydown", surTouche);

		document.body.appendChild(histogramme);
		histogramme.focus();
		return histogramme;
	}

	/* L'histogramme est injecté dans document.body, hors du shadow DOM :
	   son style est injecté une fois dans le head de la page, ce qui le rend
	   cohérent sur la passerelle comme sur Scodoc qui réutilise le composant,
	   et suit les tokens de thème (clair/sombre). */
	styleHistogramme() {
		if (document.getElementById("styleHistogrammeReleve")) {
			return;
		}
		let style = document.createElement("style");
		style.id = "styleHistogrammeReleve";
		style.textContent = `
.histogramme{
	position: fixed;
	inset: 0;
	z-index: 1000;
	background: rgba(0, 0, 0, .55);
	backdrop-filter: blur(2px);
	display: flex;
	padding: 16px;
	font-size: 12px;
	overflow: auto;
}
.histo_carte{
	box-sizing: border-box;
	width: 100%;
	max-width: 640px;
	min-width: min(460px, 100%);	/* ne force pas de défilement sur mobile */
	margin: auto;
	background: var(--fond-clair);
	color: var(--contenu);
	border-radius: 16px;
	box-shadow: 0 12px 40px rgba(0, 0, 0, .35);
	padding: 20px 24px 24px;
}
.histo_entete{
	display: flex;
	flex-wrap: wrap;
	justify-content: space-between;
	align-items: baseline;
	gap: 4px 16px;
	margin-bottom: 14px;
}
.histo_entete p{
	margin: 0;
	font-size: 15px;
	font-weight: 700;
}
.histo_entete span{
	font-size: 11px;
	opacity: .6;
}
.histo_graph{
	box-sizing: border-box;
	display: flex;
	align-items: flex-end;
	gap: 3px;
	height: 190px;
	padding-top: 20px;
	border-bottom: 2px solid var(--gris-estompe);
}
.histo_max{
	flex: 1;
	height: 100%;
	display: flex;
	align-items: flex-end;
}
.histo_max:hover .histo_visu{
	filter: brightness(1.12);
}
.histo_visu{
	position: relative;
	width: 100%;
	min-height: 2px;
	border-radius: 6px 6px 2px 2px;
	background: var(--secondaire);
	transform-origin: bottom;
	animation: histoCroissance .35s ease-out;
	transition: filter .15s;
}
.histo_visu.focus{
	background: var(--accent);
}
.histo_value{
	position: absolute;
	bottom: 100%;
	left: 0;
	right: 0;
	margin-bottom: 2px;
	text-align: center;
	font-size: 11px;
	font-weight: 700;
	color: var(--contenu);
}
.histo_visu.focus .histo_value{
	color: var(--accent);
}
.dark .histo_visu.focus .histo_value{
	color: #f26cc4;	/* accent éclairci pour rester lisible sur fond sombre */
}
.histo_index{
	position: absolute;
	top: 100%;
	left: 0;
	right: 0;
	margin-top: 4px;
	text-align: center;
	font-size: 10px;
	color: var(--contenu);
	opacity: .55;
}
.histo_visu.focus .histo_index{
	opacity: 1;
	font-weight: 700;
}
.histo_vide{
	margin: 0;
	padding: 24px 8px;
	text-align: center;
	opacity: .7;
}
.histo_note{
	margin: 20px 0 0;	/* laisse le dégagement aux étiquettes d'index sous le graphe */
	text-align: center;
	font-size: 12px;
	opacity: .75;
}
@keyframes histoCroissance{
	from{ transform: scaleY(0); }
}
/* Écran étroit : resserre espacements et polices pour que les 21
   colonnes restent lisibles sans défilement horizontal */
@media screen and (max-width: 560px){
	.histo_carte{
		padding: 16px 10px 20px;
	}
	.histo_graph{
		gap: 2px;
	}
	.histo_value, .histo_index{
		font-size: 9px;
	}
}
`;
		document.head.appendChild(style);
	}

	/* Signature conservée de l'ancien composant : [donnees, semestre, nip]
	   (nip utilisé pour le bouton PDF et l'histogramme côté serveur) */
	set showData([data, semestre, etudiant]) {
		this._donneesReleve = data;		/* conservée pour l'histogramme du semestre */

		this.showInformations(data);
		this.showSemestre(data, semestre, etudiant);
		this.showCartes(data);
		this.showUes(data);

		this.initOnglets();

		this.shadowRoot.querySelectorAll(".CTA_Liste").forEach(e => {
			e.addEventListener("click", this.listeOnOff)
		})
		this.shadowRoot.querySelectorAll(".ue").forEach(e => {
			e.addEventListener("click", this.openClose)
		})
		this.shadowRoot.querySelectorAll(".module").forEach(e => {
			e.addEventListener("click", this.moduleOnOff)
		})
		this.shadowRoot.querySelectorAll(".btn_histogramme_niveau").forEach(e => {
			e.addEventListener("click", this.clicHistogrammeNiveau)
		})
		this.shadowRoot.querySelector(".btn_ShowEmpty")?.addEventListener("click", this.ShowEmpty);

		this.shadowRoot.children[0].classList.add("ready");
	}

	/* Ancien comportement : masquait le bouton PDF. Conservé pour les
	   appelants existants ; le bouton vit désormais dans un slot côté
	   passerelle ou dans le panneau infos sinon. */
	set hidePDF(statut) {
		this.shadowRoot.querySelectorAll("form").forEach(f => {
			f.style.display = "none";
		})
	}

	template() {
		/* Mode onglets : activé uniquement par la passerelle (<releve-dut tabs>).
		   Sous Scodoc, pas d'attribut → défilement vertical classique, inchangé. */
		let onglets = this.hasAttribute("tabs");
		/* Fiche identité : en tête de page, toujours visible — quel que soit
		   l'onglet actif (mode passerelle) comme sous Scodoc. */
		let sectionEtudiant = `
		<section class=etudiant>
			<img class=studentPic src="" alt="Photo de l'étudiant" width=100 height=120>
			<div class=infoEtudiant></div>
		</section>`;
		return `
<div>	
	<main class="releve">
		<!--------------------------->
		<!-- Info. étudiant        -->
		<!--------------------------->
		${onglets ? "" : sectionEtudiant}

		<!--------------------------->
		<!-- Cartes de synthèse    -->
		<!--------------------------->
		${onglets ? sectionEtudiant : ""}
		<section class=cartesSynthese></section>

		<!--------------------------->
		<!-- Barre d'onglets       -->
		<!--------------------------->
		${onglets ? this.templateOnglets() : ""}

		<!--------------------------->
		<!-- Semestre              -->
		<!--------------------------->
		<section ${onglets ? "data-panneau=infos id=panneau-infos role=tabpanel aria-labelledby=onglet-infos" : ""}>
			<h2>Semestre</h2>
			<div class=badgesEtudiant></div>
			<div class=flex>
				<div class=infoSemestre></div>
				<div>
					<div class=decision></div>
					<div class=pdfZone></div>
					<em>Les moyennes servent à situer l'étudiant dans la promotion et ne correspondent pas à des validations.</em>
				</div>
			</div>
			${onglets ? `<slot name="infos-extra"></slot>` : ""}
		</section>

		<!--------------------------->
		<!-- UE / modules / évaluations -->
		<!--------------------------->
		<section ${onglets ? "data-panneau=ue id=panneau-ue role=tabpanel aria-labelledby=onglet-ue" : ""}>
			<div>
				<h2>UE</h2>
				<div class=CTA_Liste>
					Liste <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--contenu-inverse)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M18 15l-6-6-6 6" />
					</svg>
				</div>
			</div>
			<div class=ues></div>
			<button type=button class=btn_ShowEmpty>Montrer les évaluations sans note</button>
		</section>

		${onglets ? `
		<!--------------------------->
		<!-- Absences (slot)       -->
		<!--------------------------->
		<section data-panneau=absences id=panneau-absences role=tabpanel aria-labelledby=onglet-absences>
			<slot name="rapport-absences"></slot>
		</section>` : ""}

	</main>
</div>`;
	}

	/********************************/
	/* Onglets (mode passerelle)    */
	/********************************/
	templateOnglets() {
		let onglets = [
			["infos", "Infos générales"],
			["ue", "UE"],
			["absences", "Absences"]
		];
		return `
		<nav class=onglets role=tablist aria-label="Parties du relevé">
			${onglets.map(([id, libelle]) => `
				<button type=button role=tab data-onglet=${id} id=onglet-${id} aria-controls=panneau-${id} aria-selected=false tabindex=-1 ${id == "absences" ? "hidden" : ""}>${libelle}</button>
			`).join("")}
		</nav>`;
	}

	initOnglets() {
		if (!this.hasAttribute("tabs") || this._ongletsInit) {
			return;
		}
		if (!this.shadowRoot.querySelector(".onglets")) {
			return;
		}
		this._ongletsInit = true;
		this.shadowRoot.children[0].classList.add("enOnglets");

		/* Coller la barre d'onglets juste sous le header de la page */
		let header = document.querySelector("header");
		if (header) {
			this.style.setProperty("--topOnglets", header.offsetHeight + "px");
		}
		/* Hauteur de la barre collante mesurée en direct : sur écran étroit
		   elle peut passer sur plusieurs lignes, et sert de décalage aux
		   cibles de défilement (scroll-margin-top, voir CSS) */
		let barre = this.shadowRoot.querySelector(".onglets");
		let mesurerBarre = () => this.style.setProperty("--hauteurOnglets", (barre.offsetHeight + 24) + "px");
		mesurerBarre();
		/* La hauteur change quand les onglets passent sur plusieurs lignes
		   (rotation d'écran, zoom) : re-mesurer à chaque redimensionnement */
		if(window.ResizeObserver) {
			new ResizeObserver(mesurerBarre).observe(barre);
		}
		else {
			window.addEventListener("resize", mesurerBarre);
		}

		let boutons = [...this.shadowRoot.querySelectorAll(".onglets>button")];
		let panneaux = [...this.shadowRoot.querySelectorAll("section[data-panneau]")];

		let activer = (nom, focale) => {
			let bouton = boutons.find(b => b.dataset.onglet == nom);
			if (!bouton || bouton.hidden) {
				return false;
			}
			boutons.forEach(b => {
				let actif = (b == bouton);
				b.setAttribute("aria-selected", actif);
				b.tabIndex = actif ? 0 : -1;
			});
			panneaux.forEach(p => p.classList.toggle("panneauActif", p.dataset.panneau == nom));
			localStorage.setItem("ongletReleve", nom);
			history.replaceState(null, "", "#" + nom);
			if (focale) {
				bouton.focus();
			}
			return true;
		};
		this._activerOnglet = activer;

		boutons.forEach(bouton => {
			bouton.addEventListener("click", () => activer(bouton.dataset.onglet));
			bouton.addEventListener("keydown", ev => {
				let visibles = boutons.filter(b => !b.hidden);
				let i = visibles.indexOf(bouton);
				let cible = null;
				switch (ev.key) {
					case "ArrowRight": case "ArrowDown": cible = visibles[(i + 1) % visibles.length]; break;
					case "ArrowLeft": case "ArrowUp": cible = visibles[(i - 1 + visibles.length) % visibles.length]; break;
					case "Home": cible = visibles[0]; break;
					case "End": cible = visibles[visibles.length - 1]; break;
				}
				if (cible) {
					ev.preventDefault();
					activer(cible.dataset.onglet, true);
				}
			});
		});

		/* Onglet initial : hash de l'URL, puis mémorisation, puis défaut.
		   On mémorise la demande d'origine : si l'onglet n'est pas encore disponible
		   (ex. "absences" avant l'affichage du rapport), afficherOnglet() la reprendra. */
		this._ongletDemande = decodeURIComponent(location.hash.slice(1));
		if (!activer(this._ongletDemande)) {
			if (!activer(localStorage.getItem("ongletReleve"))) {
				activer("infos");
			}
		}
	}

	/* Appelée par la passerelle pour rendre l'onglet "absences" visible
	   lorsque le rapport d'absences est réellement affiché. */
	afficherOnglet(nom) {
		let bouton = this.shadowRoot.querySelector(".onglets>button[data-onglet='" + nom + "']");
		if (!bouton || !bouton.hidden) {
			return;
		}
		bouton.hidden = false;
		/* Si cet onglet était celui demandé (hash d'origine ou mémorisation), l'activer maintenant */
		if (this._ongletDemande == nom || localStorage.getItem("ongletReleve") == nom) {
			this._activerOnglet?.(nom);
		}
	}

	/********************************/
	/* Informations sur l'étudiant  */
	/********************************/
	showInformations(data) {
		/* Sous Scodoc (pas d'onglets), le composant pose lui-même la photo ;
		   côté passerelle, index.php la fixe selon le statut (étudiant / personnel). */
		if (!this.hasAttribute("tabs")) {
			this.shadowRoot.querySelector(".studentPic").src = "services/data.php?q=getStudentPic&nip=" + (data.etudiant.code_nip || "");
		}

		this.shadowRoot.querySelector(".infoEtudiant").innerHTML = `
			<div class=civilite>
				${this.civilite(data.etudiant.sexe)}
				${this.echappe(data.etudiant.nom)}
				${this.echappe(data.etudiant.prenom)}
			</div>
			<div class=numerosEtudiant>
				Numéro étudiant : ${this.echappe(data.etudiant.code_nip) || "~"} - 
				Code INE : ${this.echappe(data.etudiant.code_ine) || "~"}
			</div>`;
	}

	/*******************************/
	/* Information sur le semestre */
	/*******************************/
	showSemestre(data, semestre, etudiant) {
		/* Groupe de l'étudiant (le cas échéant) dans le titre */
		let groupe = data.rang_group?.[0]?.group_name;
		if (groupe) {
			this.shadowRoot.querySelector("h2").innerHTML += " — Groupe " + this.echappe(groupe);
		}

		this.showBadges(data);

		let notes = data.note || {};
		let rang = data.rang || {};
		this.shadowRoot.querySelector(".infoSemestre").innerHTML = `
			<div>
				<div class=enteteSemestre>Moyenne du semestre ${this.boutonHistogrammeNiveau()}</div><div class=enteteSemestre>${this.noteColorisee(notes.value ?? "~")}</div>
				<div class=rang>Rang :</div><div class=rang>${rang.value ?? "—"}&nbsp;/&nbsp;${rang.ninscrits ?? "—"}</div>
				<div>Moy. promo. :</div><div>${notes.moy ?? "—"}</div>
				<div>Max. promo. :</div><div>${notes.max ?? "—"}</div>
				<div>Min. promo. :</div><div>${notes.min ?? "—"}</div>
			</div>`;

		/* Situation de l'étudiant : la décision (2e et 3e parts de la phrase
		   ScoDoc) est mise en avant, comme dans l'ancien relevé */
		let parties = data.situation?.split(". ") || [];
		this.shadowRoot.querySelector(".decision").innerHTML = parties[1]
			? "<b>" + this.echappe(parties[1]) + ". " + this.echappe(parties[2] ?? "") + "</b>"
			: "";

		/* Bouton PDF : rendu par le composant uniquement hors mode onglets ;
		   côté passerelle, il est projeté dans le slot "infos-extra" */
		if (!this.hasAttribute("tabs") && semestre) {
			this.shadowRoot.querySelector(".pdfZone").innerHTML = `
				<form action="services/bulletin_PDF.php?type=DUT&sem_id=${semestre}&etudiant=${etudiant}" target=_blank method=post>
					<button type=submit>Télécharger le relevé au format PDF</button>
				</form>`;
		}
	}

	/*******************************/
	/* Badges du semestre         */
	/*******************************/
	showBadges(data) {
		let zone = this.shadowRoot.querySelector(".badgesEtudiant");
		if(!zone) { return; }
		/* Fourni par ScoDoc dans le bulletin : badges valides durant le
		   semestre et marqués "visibles sur les bulletins" */
		let badges = data.badges || [];
		zone.innerHTML = badges
			.map(badge => this.chipBadge(badge.badge ?? {}))
			.join("");
	}

	/* Pastille d'un badge : icône (PNG en base64), nom et, si le
	   département les a définis dans ScoDoc, couleurs texte/fond */
	chipBadge(badge) {
		if(!badge.name) { return ""; }
		let style = "";
		let fond = this.couleurSafe(badge.bg_color);
		let texte = this.couleurSafe(badge.fg_color);
		if(fond) { style += `background:${fond};`; }
		if(texte) { style += `color:${texte};`; }
		let icone = badge.icon
			? `<img class=badge_icon src="data:image/png;base64,${badge.icon}" alt="">`
			: "";
		return `
			<span class=badge_chip title="${this.echappe(badge.description || badge.name)}"${style ? ` style="${style}"` : ""}>
				${icone}<span class=badge_nom>${this.echappe(badge.name)}</span>
			</span>`;
	}

	/*******************************/
	/* Cartes de synthèse         */
	/*******************************/
	showCartes(data) {
		let cartes = "";

		/* Carte : moyenne du semestre + position dans la promotion */
		let notes = data.note;
		if (notes && notes.value != null && !isNaN(Number(notes.value))) {
			let classe = Number(notes.value) >= 10 ? "ok" : "ko";
			let position = "";
			let min = Number(notes.min), moy = Number(notes.moy), max = Number(notes.max);
			if (!isNaN(min) && !isNaN(max) && max > min) {
				let pct = v => Math.max(2, Math.min(98, (Number(v) - min) / (max - min) * 100));
				position = `
					<div class=barrePosition title="Promotion : min ${notes.min} - moy ${notes.moy} - max ${notes.max}">
						${isNaN(moy) ? "" : `<div class=reperePromo style=left:${pct(moy)}%></div>`}
						<div class="pointEtudiant ${classe}" style=left:${pct(notes.value)}%></div>
					</div>`;
			}
			cartes += `
				<div class="carte carte-${classe}">
					<div class=carte_titre>Moyenne du semestre</div>
					<div class=carte_valeur>${notes.value}</div>
					${position}
				</div>`;
		}

		/* Carte : rang dans la promotion */
		let rang = data.rang;
		if (rang && rang.value != null) {
			cartes += `
				<div class="carte rang">
					<div class=carte_titre>Rang</div>
					<div class=carte_valeur>${rang.value}<span class=carte_sur> / ${rang.ninscrits ?? "—"}</span></div>
					<div class=carte_detail>dans la promotion</div>
				</div>`;
		}

		this.shadowRoot.querySelector(".cartesSynthese").innerHTML = cartes
			? `<div class=cartesGrille>${cartes}</div>`
			: "";
	}

	/*******************************/
	/* UE / modules / évaluations */
	/*******************************/
	showUes(data) {
		let output = "";
		(data.ue || []).forEach(ue => {
			output += `
				<div class=ue>
					<h3>${this.echappe(ue.acronyme)}${ue.titre ? " - " + this.echappe(ue.titre) : ""}</h3>
					<div class=moyenne>Moyenne&nbsp;:&nbsp;${this.echappe(ue.note?.value ?? "~")}</div>
					<div class=ue_rang>Rang&nbsp;:&nbsp;${ue.rang ?? "—"}</div>
				</div>` + this.modules(ue.module || []);
		});
		this.shadowRoot.querySelector(".ues").innerHTML = output;

		/* Le bouton « sans note » n'a pas de raison d'être s'il n'y en a aucune */
		if (!this.shadowRoot.querySelector(".eval.sansNote")) {
			this.shadowRoot.querySelector(".btn_ShowEmpty")?.setAttribute("hidden", "");
		}
	}

	/* Un module et ses évaluations : les évaluations sont les sœurs de
	   l'en-tête (comme dans le relevé BUT) pour que le clic sur l'en-tête
	   les réduise sans se déclencher lui-même. */
	modules(modules) {
		let output = "";
		modules.forEach(mod => {
			output += `
				<div class=moduleWrap>
					<div class=module>
						<h3>${this.echappe(mod.code)} - ${this.echappe(mod.titre)} <span class=coef>Coef ${mod.coefficient ?? "?"}</span></h3>
						<div class=module_stats>
							<div class=moyenne>Moyenne&nbsp;:&nbsp;${this.echappe(mod.note?.value ?? "~")}</div>
							${this.microBarre(mod.note)}
							<div class=rang>Rang&nbsp;:&nbsp;${mod.rang?.value ?? "—"}</div>
						</div>
					</div>
					${this.evaluations(mod.evaluation || [])}
				</div>`;
		});
		return output;
	}

	evaluations(evaluations) {
		let output = "";
		evaluations.forEach(ev => {
			/* ScoDoc envoie parfois "undefined", "NP", "EXC" ou rien :
			   ces évaluations sont masquées, sauf via « Montrer les
			   évaluations sans note » (comme dans l'ancien relevé) */
			let brute = (ev.description ?? "").replaceAll("&apos;", "'");
			let note = (ev.note === null || ev.note === undefined || ev.note === "" || ev.note === "undefined") ? null : ev.note;
			let sansNote = (note === null || isNaN(Number(note)));
			output += `
				<div class="eval${sansNote ? " sansNote" : ""}">
					<div>${this.echappe(brute) || "Évaluation"}</div>
					<div>
						${note === null ? "~" : this.echappe(note)}
						<em>Coef.&nbsp;${ev.coefficient ?? "?"}</em>
					</div>
				</div>`;
		});
		return output;
	}

	/********************/
	/* Fonctions d'aide */
	/********************/
	civilite(txt) {
		switch (txt) {
			case "M": return "M.";
			case "F": return "Mme";
			default: return this.echappe(txt ?? "");
		}
	}

	echappe(txt) {
		return String(txt ?? "").replace(
			/[&<>"']/g,
			c => ({"&":"&amp;","<":"&lt;",">":"&gt;",'"':"&quot;","'":"&#39;"})[c]
		);
	}

	/* Couleur hexadécimale uniquement (#RGB ou #RRGGBB) : tout le reste
	   est ignoré, la valeur finissant dans un attribut style */
	couleurSafe(couleur) {
		return /^#(?:[0-9a-f]{3}|[0-9a-f]{6})$/i.test(couleur ?? "") ? couleur : "";
	}

	/* Moyenne colorée (vert / rouge) — réservée au semestre (cartes et
	   en-tête) : sur les fonds colorés des entêtes UE / module, les notes
	   des matières restent neutres pour rester lisibles */
	noteColorisee(valeur) {
		if (valeur === null || valeur === undefined || valeur === "" || isNaN(valeur)) {
			return this.echappe(valeur);
		}
		return `<span class="${Number(valeur) >= 10 ? "noteOk" : "noteKo"}">${valeur}</span>`;
	}

	/* Micro-barre : position d'une note de module dans la promotion */
	microBarre(note) {
		let v = Number(note?.value), min = Number(note?.min), moy = Number(note?.moy), max = Number(note?.max);
		if (isNaN(v) || isNaN(min) || isNaN(max) || max <= min) {
			return "";
		}
		let pct = val => Math.max(2, Math.min(98, (val - min) / (max - min) * 100));
		return `
			<span class=microBarre title="Promotion : min ${note.min} - moy ${note.moy} - max ${note.max}">
				${isNaN(moy) ? "" : `<span class=microBarre_repere style=left:${pct(moy)}%></span>`}
				<span class="microBarre_point ${v >= 10 ? "ok" : "ko"}" style=left:${pct(v)}%></span>
			</span>`;
	}

}
customElements.define('releve-dut', releveDUT);
