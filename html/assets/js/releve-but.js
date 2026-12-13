/* Module par Seb. L. */
class releveBUT extends HTMLElement {
	constructor() {
		super();
		this.shadow = this.attachShadow({ mode: 'open' });

		/* Config par defaut */
		this.config = {
			showURL: true
		};

		/* Template du module */
		this.shadow.innerHTML = this.template();

		/* Style du module */
		const cssV = window.releveButCssV ? "?v=" + window.releveButCssV : "";	/* Versionnage optionnel (passerelle) ; vide sous Scodoc */
		const styles = document.createElement('link');
		styles.setAttribute('rel', 'stylesheet');
		if (location.href.split("/")[3] == "ScoDoc") {
			styles.setAttribute('href', '/ScoDoc/static/css/releve-but.css' + cssV);	// Scodoc
		} else {
			styles.setAttribute('href', '/assets/styles/releve-but.css' + cssV);		// Passerelle
		}
		this.shadow.appendChild(styles);
	}
	listeOnOff() {
		this.parentElement.parentElement.classList.toggle("listeOff");
		this.parentElement.parentElement.querySelectorAll(".moduleOnOff").forEach(e => {
			e.classList.remove("moduleOnOff")
		})
	}
	moduleOnOff() {
		this.parentElement.classList.toggle("moduleOnOff");
	}
	goTo() {
		let module = this.dataset.module;
		let composant = this.getRootNode().host;	/* le listener est appelé avec this = l'élément cliqué */
		let cible = this.getRootNode().querySelector("#Module_" + module);
		/* Mode onglets : activer le panneau qui contient le module avant de défiler */
		if (cible && composant && composant._activerOnglet) {
			let panneau = cible.closest("section[data-panneau]");
			if (panneau && !panneau.classList.contains("panneauActif")) {
				composant._activerOnglet(panneau.dataset.panneau);
			}
		}
		cible?.scrollIntoView();
	}

	/* Comme goTo(), mais pour les blocs UE du récapitulatif des moyennes */
	goToUE() {
		let cible = this.getRootNode().querySelector("#UE_" + this.dataset.cible);
		let composant = this.getRootNode().host;	/* le listener est appelé avec this = l'élément cliqué */
		/* Mode onglets : activer le panneau qui contient le bloc avant de défiler */
		if (cible && composant && composant._activerOnglet) {
			let panneau = cible.closest("section[data-panneau]");
			if (panneau && !panneau.classList.contains("panneauActif")) {
				composant._activerOnglet(panneau.dataset.panneau);
			}
		}
		cible?.scrollIntoView();
	}

	afficherHistogramme() {
		let idEval = this.parentElement.dataset.id;
		let noteActuelle = parseInt(this.parentElement.dataset.note);
		fetch("services/data.php?q=listeNotes&eval=" + idEval)
		.then(r=>r.json())
		.then(liste=>{
			/* this = le bouton (liaison d'écouteur directe) : on atteint
			   le composant via l'hôte de la racine ombre. */
			let composant = this.getRootNode().host;
			let contenu;
			if(liste[0] == "too low") {
				contenu = "<p class=histo_vide>Pas assez d'étudiants pour afficher les données.</p>";
			} else {
				let bucket = new Array(21).fill(0);
				liste.forEach(note=>{
					bucket[Math.floor(note)]++;
				})
				contenu = `
					<div class=histo_entete><p>Nombre d'étudiants par note</p><span>Échap ou clic pour fermer</span></div>
					<div class=histo_graph>${composant.barresHistogramme(bucket, noteActuelle)}</div>`;
			}
			composant.ouvrirHistogramme(contenu, "Histogramme des notes de la promotion");
		})		
	}

	/*******************************/
	/* Histogrammes par niveau (UE, ressource, semestre)
	   Passerelle uniquement : le composant doit recevoir l'attribut
	   "semestre-id" (sous Scodoc, aucun bouton n'est rendu). */

	/* Bouton d'histogramme posé dans les blocs UE / module / semestre */
	boutonHistogrammeNiveau(niveau, code, libelle) {
		if(!this.getAttribute("semestre-id") || !config.histogramme) {
			return "";
		}
		return `
			<button type=button class=btn_histogramme_niveau data-histo-niveau="${niveau}" data-histo-code="${code}" aria-label="Afficher la répartition de la promotion — ${libelle}">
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
		let niveau = bouton.dataset.histoNiveau;		// semestre | ue | ressource
		let code = bouton.dataset.histoCode;
		let titre = niveau == "semestre" ? "Moyenne du semestre — promotion"
			: `Moyenne de ${code} — promotion`;

		/* La fenêtre s'ouvre immédiatement : côté serveur, deux appels
		   (bulletin + resultats) prennent une à deux secondes. */
		let boite = composant.ouvrirHistogramme(
			"<p class=histo_vide>Chargement de la répartition de la promotion …</p>",
			`Histogramme — ${titre}`
		);

		composant._histosSemestre().then(histos=>{
			if(!boite.isConnected) { return; }		/* fenêtre fermée entre-temps */
			let donnee = niveau == "semestre" ? histos.semestre
				: niveau == "ue" ? (histos.ues || {})[code]
				: (histos.ressources || {})[code];
			let maNote = composant.moyennePerso(niveau, code);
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

	/* Moyenne personnelle de l'étudiant pour situer sa moyenne dans
	   l'histogramme. Les moyennes officielles du relevé (Scodoc) sont
	   prioritaires : les répartitions de la promotion sont construites
	   avec ces mêmes valeurs, le repère personnel reste donc cohérent
	   avec la carte « Moyenne du semestre » et avec les barres.
	   Repli sur un recalcul depuis les évaluations (coef. officiels ;
	   absences « ABS » comptées 0 comme Scodoc, « ~ » et « EXC »
	   exclues) quand la moyenne officielle manque :
	   ressource = pondérée (coef. des évaluations) ;
	   UE = pondérée (coef. des modules) + bonus - malus ;
	   semestre = moyenne simple des moyennes d'UE. */
	moyennePerso(niveau, code) {
		let data = this._donneesReleve;
		if(!data) { return null; }

		/* Semestre : la moyenne générale officielle (pondérée par les
		   ECTS) est celle affichée sur la carte, utilisée telle quelle */
		if(niveau == "semestre") {
			let officielle = this._noteOfficielle(data.semestre?.notes);
			if(officielle !== null) { return officielle; }
		}

		let moyenneRessource = {};
		Object.entries({...(data.ressources || {}), ...(data.saes || {})}).forEach(([codeModule, mod]) => {
			let officielle = this._noteOfficielle(mod.moyenne);
			if(officielle !== null) { moyenneRessource[codeModule] = officielle; return; }
			let coefs = {};
			let notes = {};
			(mod.evaluations || []).forEach(ev=>{
				coefs[ev.id] = parseFloat(ev.coef) || 0;
				let valeur = ev.note ? parseFloat(ev.note.value) : NaN;
				if(isFinite(valeur)) {
					notes[ev.id] = valeur;
				} else if(ev.note && ev.note.value == "ABS") {
					notes[ev.id] = 0;
				}
			});
			let m = this._moyennePonderee(notes, coefs);
			if(m !== null) { moyenneRessource[codeModule] = m; }
		});

		if(niveau == "ressource") {
			return moyenneRessource[code] ?? null;
		}

		let moyenneUE = {};
		Object.entries({...(data.ues || {}), ...(data.ues_capitalisees || {})}).forEach(([nomUE, dataUE]) => {
			let officielle = this._noteOfficielle(dataUE.moyenne);
			if(officielle !== null) { moyenneUE[nomUE] = officielle; return; }
			let coefs = {};
			Object.entries({...(dataUE.ressources || {}), ...(dataUE.saes || {})}).forEach(([codeModule, mod]) => {
				coefs[codeModule] = parseFloat(mod.coef) || 0;
			});
			let ajustement = (parseFloat(dataUE.bonus) || 0) - (parseFloat(dataUE.malus) || 0);
			let notesModule = {};
			Object.keys(coefs).forEach(c => {
				if(moyenneRessource[c] !== undefined) { notesModule[c] = moyenneRessource[c]; }
			});
			let m = this._moyennePonderee(notesModule, coefs);
			if(m !== null) { moyenneUE[nomUE] = m + ajustement; }
		});

		if(niveau == "ue") {
			return moyenneUE[code] ?? null;
		}

		let valeurs = Object.values(moyenneUE);
		return valeurs.length ? valeurs.reduce((a, b) => a + b, 0) / valeurs.length : null;
	}

	_moyennePonderee(notes, coefs) {
		let numerateur = 0;
		let denominateur = 0;
		Object.entries(coefs).forEach(([id, coef]) => {
			if(notes[id] !== undefined) {
				numerateur += notes[id] * coef;
				denominateur += coef;
			}
		});
		return denominateur > 0 ? numerateur / denominateur : null;
	}

	/* Moyenne personnelle officielle d'un niveau du relevé : « moyenne »
	   est un objet {value,…} (Scodoc) ou une note brute ; « ~ » (pas de
	   note) et toute valeur non numérique donnent null */
	_noteOfficielle(moyenne) {
		let valeur = (moyenne !== null && typeof moyenne === "object") ? moyenne.value : moyenne;
		let note = parseFloat(valeur);
		return isFinite(note) ? note : null;
	}

	/* Construction du contenu de la carte d'histogramme (niveaux UE / ressource / semestre) */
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

	/* Les 21 barres de l'histogramme (partagées avec l'histogramme par évaluation) */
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

	set setConfig(config) {
		this.config.showURL = config.showURL ?? this.config.showURL;
	}

	set showData(data) {
		this._donneesReleve = data;		/* conservée pour le calcul des moyennes personnelles (histogrammes) */

		this.showInformations(data);
		this.showSemestre(data);
		this.showCartes(data);
		this.showSynthese(data);
		this.showEvaluations(data);
		
		this.showCustom(data);

		this.setOptions(data.options);

		this.initOnglets();

		this.shadow.querySelectorAll(".CTA_Liste").forEach(e => {
			e.addEventListener("click", this.listeOnOff)
		})
		this.shadow.querySelectorAll(".ue, .module").forEach(e => {
			e.addEventListener("click", this.moduleOnOff)
		})
		this.shadow.querySelectorAll(":not(.ueBonus)+.syntheseModule").forEach(e => {
			e.addEventListener("click", this.goTo)
		})
		this.shadow.querySelectorAll(".btn_histogramme").forEach(e => {
			e.addEventListener("click", this.afficherHistogramme)
		})
		this.shadow.querySelectorAll(".btn_histogramme_niveau").forEach(e => {
			e.addEventListener("click", this.clicHistogrammeNiveau)
		})
		/* Récapitulatif des moyennes : chaque ligne rejoint le bloc UE correspondant */
		this.shadow.querySelectorAll(".recapLigne[data-cible]").forEach(e => {
			e.addEventListener("click", this.goToUE)
			e.addEventListener("keydown", ev => {
				if(ev.key === "Enter" || ev.key === " ") {
					ev.preventDefault();
					this.goToUE.call(e);
				}
			})
		})
		/* Carte moyenne : ouvre l'histogramme de la moyenne générale */
		this.shadow.querySelectorAll(".carte_cliquable[data-histo-niveau]").forEach(e => {
			e.addEventListener("click", this.clicHistogrammeNiveau)
			e.addEventListener("keydown", ev => {
				if(ev.key === "Enter" || ev.key === " ") {
					ev.preventDefault();
					this.clicHistogrammeNiveau.call(e, ev);
				}
			})
		})
		/* Carte absences : ouvre l'onglet "Absences" (rapport d'absences).
		   Liaison posée même quand l'onglet est encore masqué — l'activation
		   échoue alors silencieusement ; le rendu cliquable est géré par
		   _marquerCarteAbsences(). */
		let carteAbsences = this.shadow.querySelector(".cartesSynthese .absencesRecap");
		if (carteAbsences) {
			let ouvrirAbsences = () => this._activerOnglet?.("absences", true);
			carteAbsences.addEventListener("click", ouvrirAbsences)
			carteAbsences.addEventListener("keydown", ev => {
				if(ev.key === "Enter" || ev.key === " ") {
					ev.preventDefault();
					ouvrirAbsences();
				}
			})
		}

		this.shadow.children[0].classList.add("ready");
	}

	template() {
		/* Mode onglets : activé uniquement par la passerelle (<releve-but tabs>).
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

		<!--------------------------------------------------------------------------------------->
		<!-- Zone spéciale pour que les IUT puisse ajouter des infos locales sur la passerelle -->
		<!--------------------------------------------------------------------------------------->
		<section class=custom ${onglets ? "data-panneau=infos" : ""}></section>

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
			<h2>Semestre </h2>
			<div class=badgesSemestre></div>
			<div class=flex>
				<div class=infoSemestre></div>
				<div>
					<div class=decision_annee></div>
					<div class=decision></div>
					<div class="ects" id="ects_tot"></div>
					<div class=dateInscription>Inscrit le </div>
					<em>Les moyennes servent à situer l'étudiant dans la promotion et ne correspondent pas à des validations de compétences ou d'UE.</em>
				</div>
			</div>
			${onglets ? `<slot name="infos-extra"></slot>` : ""}
		</section>

		<!--------------------------->
		<!-- Synthèse              -->
		<!--------------------------->
		<section ${onglets ? "data-panneau=synthese id=panneau-synthese role=tabpanel aria-labelledby=onglet-synthese" : ""}>
			<div>
				<div>
					<h2>Compétences</h2>
					<em>La moyenne des ressources dans une UE dépend des poids donnés aux évaluations.</em>
				</div>
				<div class=CTA_Liste>
					Liste <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--contenu-inverse)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M18 15l-6-6-6 6" />
					</svg>
				</div>
			</div>
			<div class=recapMoyennes></div>
			<div class=synthese></div>
		</section>

		<!--------------------------->
		<!-- Evaluations           -->
		<!--------------------------->
		<section ${onglets ? "data-panneau=ressources id=panneau-ressources role=tabpanel aria-labelledby=onglet-ressources" : ""}>
			<div>
				<h2>Ressources</h2>
				<div class=CTA_Liste>
					Liste <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--contenu-inverse)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M18 15l-6-6-6 6" />
					</svg>
				</div>
			</div>
			<div class=evaluations></div>
		</section>

		<section ${onglets ? "data-panneau=sae id=panneau-sae role=tabpanel aria-labelledby=onglet-sae" : ""}>
			<div>
				<h2>SAÉ</h2>
				<div class=CTA_Liste>
					Liste <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="var(--contenu-inverse)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
						<path d="M18 15l-6-6-6 6" />
					</svg>
				</div>
			</div>
			<div class=sae></div>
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
			["synthese", "Compétences"],
			["ressources", "Ressources"],
			["sae", "SAÉ"],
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
		if (!this.shadow.querySelector(".onglets")) {
			return;
		}
		this._ongletsInit = true;
		this.shadow.children[0].classList.add("enOnglets");

		/* Coller la barre d'onglets juste sous le header de la page */
		let header = document.querySelector("header");
		if (header) {
			this.style.setProperty("--topOnglets", header.offsetHeight + "px");
		}
		/* Hauteur de la barre collante mesurée en direct : sur écran étroit
		   elle peut passer sur plusieurs lignes, et sert de décalage aux
		   cibles de défilement (scroll-margin-top, voir CSS) */
		let barre = this.shadow.querySelector(".onglets");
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

		let boutons = [...this.shadow.querySelectorAll(".onglets>button")];
		let panneaux = [...this.shadow.querySelectorAll("section[data-panneau]")];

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
		let bouton = this.shadow.querySelector(".onglets>button[data-onglet='" + nom + "']");
		if (!bouton || !bouton.hidden) {
			return;
		}
		bouton.hidden = false;
		if (nom == "absences") { this._marquerCarteAbsences(); }	/* la carte absences devient le raccourci de l'onglet */
		/* Si cet onglet était celui demandé (hash d'origine ou mémorisation), l'activer maintenant */
		if (this._ongletDemande == nom || localStorage.getItem("ongletReleve") == nom) {
			this._activerOnglet?.(nom);
		}
	}

	/********************************/
	/* Informations sur l'étudiant  */
	/********************************/
	showInformations(data) {
		//this.shadow.querySelector(".studentPic").src = data.etudiant.photo_url || "default_Student.svg";

		let output = '';

		if (this.config.showURL) {
			output += `<a href="${data.etudiant.fiche_url}" class=info_etudiant>`;
		} else {
			output += `<div class=info_etudiant>`;
		}

		output += `
				<div class=civilite>
					${this.civilite(data.etudiant.civilite)}
					${data.etudiant.nom}
					${data.etudiant.prenom}`;

		if (data.etudiant.date_naissance) {
			output += ` <div class=dateNaissance>né${(data.etudiant.civilite == "F") ? "e" : ""} le ${this.ISOToDate(data.etudiant.date_naissance)}</div>`;
		}

		output += `
				</div>
				<div class=numerosEtudiant>
					Numéro étudiant : ${data.etudiant.code_nip || "~"} - 
					Code INE : ${data.etudiant.code_ine || "~"}
				</div>
				<div>${data.formation.titre}</div>
		`;
		if (this.config.showURL) {
			output += `</a>`;
		} else {
			output += `</div>`;
		}

		this.shadow.querySelector(".infoEtudiant").innerHTML = output;
	}

	/*******************************/
	/* Affichage local             */
	/*******************************/
	showCustom(data) {
		this.shadow.querySelector(".custom").innerHTML = data.custom || "";
	}

	/*******************************/
	/* Information sur le semestre */
	/*******************************/
	libelleDecision(code) {
		const correspondanceCodes = {
			"ADM": "Admis",
			"ADJ": "Admis par décision de jury",
			"PASD": "Passage de droit : tout n'est pas validé, mais d'après les règles du BUT, vous passez",
			"PAS1NCI": "Vous passez par décision de jury mais attention, vous n'avez pas partout le niveau suffisant",
			"RED": "Ajourné mais autorisé à redoubler",
			"NAR": "Non admis et non autorisé à redoubler : réorientation",
			"DEM": "Démission",
			"ABAN": "Abandon constaté sans lettre de démission",
			"RAT": "En attente d'un rattrapage",
			"EXCLU": "Exclusion dans le cadre d'une décision disciplinaire",
			"DEF": "Défaillance : non évalué par manque d'assiduité",
			"ABL": "Année blanche"
		}
		return correspondanceCodes[code] || code;
	}

	showSemestre(data) {
		if(data.semestre.groupes[0]?.group_name) {
			let groupesTxt = "";
			data.semestre.groupes.forEach(e=>{
				groupesTxt += " - " + e.group_name;
			})
			this.shadow.querySelector("h2").innerHTML += data.semestre.numero + groupesTxt;
		} else {
			this.shadow.querySelector("h2").innerHTML += data.semestre.numero;
		}
		
		this.shadow.querySelector(".dateInscription").innerHTML += this.ISOToDate(data.semestre.inscription);
		let output = `
			<div>
				<div class=enteteSemestre>Moyenne&nbsp;</div><div class=enteteSemestre>${this.noteColorisee(data.semestre.notes.value)}</div>
				<div class=rang>Rang :</div><div class=rang>${data.semestre.rang.value} / ${data.semestre.rang.total}</div>
				<div>Max. promo. :</div><div>${data.semestre.notes.max}</div>
				<div>Moy. promo. :</div><div>${data.semestre.notes.moy}</div>
				<div>Min. promo. :</div><div>${data.semestre.notes.min}</div>
			</div>
			${(() => {
				if ((!data.semestre.rang.groupes) ||
					(Object.keys(data.semestre.rang.groupes).length == 0)) {
					return "";
				}
				let output = "";
				let [idGroupe, dataGroupe] = Object.entries(data.semestre.rang.groupes)[0];
				output += `<div>
					<div class=enteteSemestre>${data.semestre.groupes[0]?.group_name}</div><div></div>
					<div class=rang>Rang :</div><div class=rang>${dataGroupe.value} / ${dataGroupe.total}</div>
					<!--<div>Max. groupe :</div><div>${dataGroupe.max || "-"}</div>
					<div>Moy. groupe :</div><div>${dataGroupe.moy || "-"}</div>
					<div>Min. groupe :</div><div>${dataGroupe.min || "-"}</div>-->
				</div>`;
				return output;
			})()}
			<div class=absencesRecap>
				<div class=enteteSemestre>Absences</div><div class=enteteSemestre>1/2 jour.</div>
				<div class=abs>Non justifiées</div>
				<div>${data.semestre.absences?.injustifie ?? "-"}</div>
				<div class=abs>Total</div><div>${data.semestre.absences?.total ?? "-"}</div>
			</div>`;
		if (data.semestre.decision_rcue?.length) {
			output += `
			<div>
				<div class=enteteSemestre>RCUE</div><div></div>
				${(() => {
					let output = "";
					data.semestre.decision_rcue.forEach(competence => {
						output += `<div class=competence>${competence.niveau.competence.titre}</div><div>${competence.code}</div>`;
					})
					return output;
				})()}
				</div>
			</div>`
		}
		if (data.semestre.decision_ue?.length) {
			output += `
			<div>
				<div class=enteteSemestre>UE</div><div></div>
				${(() => {
					let output = "";
					data.semestre.decision_ue.forEach(ue => {
						output += `<div class=competence>${ue.acronyme}</div><div>${ue.code}</div>`;
					})
					return output;
				})()}
				</div>
			</div>`
		}
		/*${data.semestre.groupes.map(groupe => {
			return `
					<div>
						<div class=enteteSemestre>Groupe</div><div class=enteteSemestre>${groupe.nom}</div>
						<div class=rang>Rang :</div><div class=rang>${groupe.rang.value} / ${groupe.rang.total}</div>
						<div>Max. groupe :</div><div>${groupe.notes.max}</div>
						<div>Moy. groupe :</div><div>${groupe.notes.min}</div>
						<div>Min. groupe :</div><div>${groupe.notes.min}</div>
					</div>
				`;
			}).join("")
		}*/
		this.shadow.querySelector(".infoSemestre").innerHTML = output;

		if (data.semestre.decision_annee?.code) {
			this.shadow.querySelector(".decision_annee").innerHTML = "Décision année : " + data.semestre.decision_annee.code + " - " + this.libelleDecision(data.semestre.decision_annee.code);
		}

		this.shadow.querySelector(".decision").innerHTML = data.semestre.situation || "";
		/*if (data.semestre.decision?.code) {
			this.shadow.querySelector(".decision").innerHTML = "Décision jury: " + (data.semestre.decision?.code || "");
		}*/
		this.shadow.querySelector("#ects_tot").innerHTML = "ECTS&nbsp;:&nbsp;" + (data.semestre.ECTS?.acquis ?? "-") + "&nbsp;/&nbsp;" + (data.semestre.ECTS?.total ?? "-");

		this.showBadges(data);
	}

	/*******************************/
	/* Badges du semestre         */
	/*******************************/
	showBadges(data) {
		let zone = this.shadow.querySelector(".badgesSemestre");
		if(!zone) { return; }
		/* Fourni par ScoDoc dans le bulletin : badges valides durant le
		   semestre et marqués "visibles sur les bulletins" */
		let badges = data.semestre?.badges || [];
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
		let notes = data.semestre.notes;
		if (notes && notes.value != null && !isNaN(Number(notes.value))) {
			let classe = Number(notes.value) >= 10 ? "ok" : "ko";
			/* La carte devient le déclencheur de l'histogramme de la
			   moyenne générale (même garde que boutonHistogrammeNiveau) */
			let histo = (this.getAttribute("semestre-id") && config.histogramme);
			let attrsHisto = histo
				? ` data-histo-niveau="semestre" role=button tabindex=0 aria-label="Afficher l'histogramme de la moyenne du semestre — promotion"`
				: "";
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
				<div class="carte carte-${classe}${histo ? " carte_cliquable" : ""}"${attrsHisto}>
					<div class=carte_titre>Moyenne du semestre</div>
					<div class=carte_valeur>${notes.value}</div>
					${position}
				</div>`;
		}

		/* Carte : décision d'année (ou rang en l'absence de décision) */
		let decision = data.semestre.decision_annee?.code;
		let rang = data.semestre.rang;
		if (decision) {
			let classe = ["ADM", "ADJ", "PASD"].includes(decision) ? "carte-ok" : (decision == "PAS1NCI" ? "carte-alerte" : "carte-ko");
			cartes += `
				<div class="carte ${classe}">
					<div class=carte_titre>Décision année</div>
					<div class=carte_valeur>${decision}</div>
					<div class=carte_detail>${this.libelleDecision(decision)}</div>
				</div>`;
		} else if (rang && rang.value != null) {
			cartes += `
				<div class="carte rang">
					<div class=carte_titre>Rang</div>
					<div class=carte_valeur>${rang.value}<span class=carte_sur> / ${rang.total}</span></div>
					<div class=carte_detail>dans la promotion</div>
				</div>`;
		}

		/* Carte : absences — le nombre non justifié mis en avant,
		   le total rappelé en petit et l'unité de comptage (metrique)
		   renvoyée par ScoDoc, en petit caractère à la suite du nombre */
		let absences = data.semestre.absences;
		if (absences) {
			let unite = absences.metrique
				? ` <span class=carte_unite>${absences.metrique.toLowerCase()}</span>`
				: "";
			cartes += `
				<div class="carte absencesRecap">
					<div class=carte_titre>Absences non justifiées</div>
					<div class=carte_valeur>${absences.injustifie ?? 0}${unite}</div>
					<div class=carte_detail>sur un total de ${absences.total ?? "-"}</div>
				</div>`;
		}

		this.shadow.querySelector(".cartesSynthese").innerHTML = cartes
			? `<div class=cartesGrille>${cartes}</div>`
			: "";
		this._marquerCarteAbsences();
	}

	/* La carte absences devient le raccourci de l'onglet "Absences" —
	   uniquement si le rapport d'absences est réellement affiché
	   (l'onglet correspondant est rendu visible par la passerelle
	   via afficherOnglet(), après le rendu des cartes) */
	_marquerCarteAbsences() {
		let carte = this.shadow.querySelector(".cartesSynthese .absencesRecap");
		if (!carte) { return; }
		let bouton = this.shadow.querySelector(".onglets>button[data-onglet='absences']");
		let actif = !!(this.hasAttribute("tabs") && bouton && !bouton.hidden);
		carte.classList.toggle("carte_cliquable", actif);
		if (actif) {
			carte.setAttribute("role", "button");
			carte.tabIndex = 0;
			carte.setAttribute("aria-label", "Ouvrir l'onglet « Absences » — rapport d'absences");
		} else {
			carte.removeAttribute("role");
			carte.removeAttribute("tabindex");
			carte.removeAttribute("aria-label");
		}
	}

	/*******************************/
	/* Synthèse                    */
	/*******************************/
	showSynthese(data) {
		let output = ``;
		/* Fusion et tri des UE et UE capitalisées */
		let fusionUE = [
			...Object.entries(data.ues),
			...Object.entries(data.ues_capitalisees)
		].sort((a, b) => {
			return a[1].numero - b[1].numero
		});

		/* Récapitulatif des moyennes : une ligne par compétence (UE) */
		this._recapMoyennes(fusionUE);

		/* Affichage */
		fusionUE.forEach(([ue, dataUE]) => {
			if (dataUE.type == 1) {		// UE Sport / Bonus
				output += `
					<div>
						<div class="ue ueBonus">
							<h3>Bonus</h3>
							<div>${dataUE.bonus_description}</div>
						</div>
						${this.ueSport(dataUE.modules)}
					</div>
				`;
			} else {
				output += `
					<div id="UE_${ue.replace(/[^a-zA-Z0-9]/g, "")}">
						<div class="ue ${dataUE.date_capitalisation?"capitalisee":""}">
							<h3>
								${ue}${(dataUE.titre) ? " - " + dataUE.titre : ""}
							</h3>
							<div>
								<div class=moyenne>Moyenne&nbsp;:&nbsp;${dataUE.moyenne?.value || dataUE.moyenne || "-"}</div>
								<div class=ue_rang>Rang&nbsp;:&nbsp;${dataUE.moyenne?.rang}&nbsp;/&nbsp;${dataUE.moyenne?.total}</div>
								<div class=info>`;
				if(!dataUE.date_capitalisation){		
					output += `		Bonus&nbsp;:&nbsp;${dataUE.bonus || 0}&nbsp;- `;
					if(dataUE.malus >= 0) {
						output += `Malus&nbsp;:&nbsp;${dataUE.malus || 0}`;
					} else {
						output += `Bonus&nbsp;complémentaire&nbsp;:&nbsp;${-dataUE.malus || 0}`;
					}
									
				} else {
					output += `		le ${this.ISOToDate(dataUE.date_capitalisation.split("T")[0])} <a href="${dataUE.bul_orig_url}">dans ce semestre</a>`;
				}

				output += `			<span class=ects>&nbsp;-
										ECTS&nbsp;:&nbsp;${dataUE.ECTS?.acquis ?? "-"}&nbsp;/&nbsp;${dataUE.ECTS?.total ?? "-"}
									</span>
								</div>
							</div>`;
				/*<div class=absences>
					<div>Abs&nbsp;N.J.</div><div>${dataUE.absences?.injustifie || 0}</div>
					<div>Total</div><div>${dataUE.absences?.total || 0}</div>
				</div>*/
				/* Histogramme promo : pas pour les UE capitalisées (leurs modules
				   n'existent plus dans les évaluations du semestre) */
				if(!dataUE.date_capitalisation){
					output += this.boutonHistogrammeNiveau("ue", ue, `moyenne de l'UE ${ue}`);
				}
				output += "</div>";

				if(!dataUE.date_capitalisation){
					output += 
						this.synthese(data, dataUE.ressources) +
						this.synthese(data, dataUE.saes);
				}
						
				output += "</div>";
			}
		});
		this.shadow.querySelector(".synthese").innerHTML = output;
	}

	/* Récapitulatif des moyennes : une petite vignette par compétence (UE) —
	   moyenne, rang — en tête de la liste. Chaque vignette est cliquable et
	   rejoint le bloc détaillé correspondant. Les UE Sport / Bonus (type 1)
	   n'ont pas de moyenne : elles sont exclues du récapitulatif. */
	_recapMoyennes(fusionUE) {
		let zone = this.shadow.querySelector(".recapMoyennes");
		if(!zone) { return; }
		let lignes = "";
		fusionUE.forEach(([ue, dataUE]) => {
			if (dataUE.type == 1) { return; }
			let idCible = ue.replace(/[^a-zA-Z0-9]/g, "");
			let capitalisee = !!dataUE.date_capitalisation;

			/* Moyenne : valeur seule ou objet Scodoc {value, rang, total} */
			let moyenne = dataUE.moyenne?.value ?? dataUE.moyenne;
			if(moyenne !== null && typeof moyenne === "object") { moyenne = null; }
			/* Vignette bordée vert / rouge selon la moyenne, comme les cartes */
			let valeur = Number(moyenne);
			let classe = (moyenne !== null && isFinite(valeur)) ? (valeur >= 10 ? " ok" : " ko") : "";

			/* Pas de rang pour les UE capitalisées (comme dans le bloc) */
			let rang = (!capitalisee && dataUE.moyenne?.rang != null)
				? `<div class=recap_rang>Rang&nbsp;:&nbsp;${dataUE.moyenne.rang}&nbsp;/&nbsp;${dataUE.moyenne.total}</div>`
				: "";

			lignes += `
				<div class="recapLigne${classe}${capitalisee ? " capitalisee" : ""}" data-cible="${idCible}" role=button tabindex=0 aria-label="Aller à la synthèse de ${this.echappe(ue)}${dataUE.titre ? " - " + this.echappe(dataUE.titre) : ""}">
					<div class=recap_haut>
						<div class=recap_code>${ue}${capitalisee ? " <em>capitalisée</em>" : ""}</div>
						<div class=recap_note>${this.noteColorisee(moyenne ?? "-")}</div>
					</div>
					<div class=recap_libelle>${dataUE.titre || ""}</div>
					${rang}
				</div>`;
		});
		zone.innerHTML = lignes
			? `
				<div class=recap_titre>Récapitulatif des moyennes</div>
				<div class=recap_lignes>${lignes}</div>`
			: "";
	}

	synthese(data, modules) {
		let output = "";
		Object.entries(modules).forEach(([module, dataModule]) => {
			let titre = data.ressources[module]?.titre || data.saes[module]?.titre;
			//let url = data.ressources[module]?.url || data.saes[module]?.url;
			output += `
				<div class=syntheseModule data-module="${module.replace(/[^a-zA-Z0-9]/g, "")}">
					<div>${module}&nbsp;- ${titre}</div>
					<div>
						${this.noteColorisee(dataModule.moyenne)}
						<em>Coef.&nbsp;${dataModule.coef}</em>
					</div>
				</div>
			`;
		})
		return output;
	}
	ueSport(modules) {
		let output = "";
		Object.values(modules).forEach((module) => {
			Object.values(module.evaluations).forEach((evaluation) => {
				output += `
					<div class=syntheseModule>
						<div>${module.titre} - ${evaluation.description || "Note"}</div>
						<div>
							${this.noteColorisee(evaluation.note.value ?? "-")}
							<em>Coef.&nbsp;${evaluation.coef}</em>
						</div>
					</div>
				`;
			})
		})
		return output;
	}

	/*******************************/
	/* Evaluations                 */
	/*******************************/
	showEvaluations(data) {
		this.shadow.querySelector(".evaluations").innerHTML = this.module(data.ressources);
		this.shadow.querySelector(".sae").innerHTML += this.module(data.saes);

		/* Mode onglets : masquer l'onglet SAÉ s'il n'y a pas de SAÉ */
		if (this.hasAttribute("tabs") && Object.keys(data.saes || {}).length == 0) {
			this.shadow.querySelector(".onglets>button[data-onglet=sae]")?.setAttribute("hidden", "");
		}

		const newEvals = this.shadow.querySelectorAll(".new-eval");
		newEvals.forEach(el => {
			el.addEventListener("click", () => this.addSeenEvaluation(el));
		});
	}

	getSeenEvaluations()
	{		
		const seenEvaluations = localStorage.getItem("seenEvaluations");
		if(seenEvaluations !== null){
			const seenEvaluationsParsed = JSON.parse(seenEvaluations);
			if(Array.isArray(seenEvaluationsParsed)){
				return seenEvaluationsParsed;
			}
		}
		return [];
	}

	addSeenEvaluation(el)
	{
		const seenEvaluations = this.getSeenEvaluations();
		// Éviter les doublons
		if(seenEvaluations.find((evaluation) => evaluation.id === el.dataset.id)){
			return;
		}
		seenEvaluations.push({
			id: el.dataset.id,
			note: el.dataset.note
		});
		localStorage.setItem("seenEvaluations", JSON.stringify(seenEvaluations));
		el.classList.remove("new-eval");
	}

	removeSeenEvaluation(index){
		const seenEvaluations = this.getSeenEvaluations();
		seenEvaluations.splice(index, 1);
		localStorage.setItem("seenEvaluations", JSON.stringify(seenEvaluations));
	}

	isNewEvaluation(evaluation)
	{
		const seenEvaluations = this.getSeenEvaluations();
		const index = seenEvaluations.findIndex(e => parseInt(e.id) === evaluation.id);
		if(index === -1){
			return true;
		}
		if(seenEvaluations[index].note !== evaluation.note.value){
			this.removeSeenEvaluation(index);
			return true;
		}
		return false;
	}

	module(module) {
		let output = "";
		Object.entries(module).forEach(([numero, content]) => {
			output += `
				<div id="Module_${numero.replace(/[^a-zA-Z0-9]/g, "")}">
					<div class=module>
						<h3>${this.URL(content.url, `${numero} - ${content.titre}`)}</h3>
						${(content.moyenne?.value != null || content.moyenne?.moy != null) ? `
						<div class=module_stats>
							${(content.moyenne?.value != null) ? `<div class=moyenne>Moyenne&nbsp;:&nbsp;${content.moyenne.value}</div>` : ""}
							${(content.moyenne?.rang != null) ? `<div class=rang>Rang&nbsp;:&nbsp;${content.moyenne.rang}&nbsp;/&nbsp;${content.moyenne.total}</div>` : ""}
							${(content.moyenne?.moy != null) ? `<div class=info>Min&nbsp;:&nbsp;${content.moyenne.min}&nbsp;-&nbsp;Max&nbsp;:&nbsp;${content.moyenne.max}</div>` : ""}
						</div>` : ""}
						<div class=absences>
							<div>Abs&nbsp;inj.</div><div>${content.absences?.injustifie || 0}</div>
							<div>Total</div><div>${content.absences?.total || 0}</div>
						</div>
						${this.boutonHistogrammeNiveau("ressource", numero, numero)}
					</div>
					${this.evaluation(content.evaluations)}
				</div>
			`;
		})
		return output;
	}

	evaluation(evaluations) {
		let output = "";
		evaluations.forEach((evaluation) => {
			const isNewEvaluation = this.isNewEvaluation(evaluation);
			output += `
				<div class="eval ${isNewEvaluation ? "new-eval" : ""}" data-id="${evaluation.id}" data-note="${evaluation.note.value}">
					<div>${this.URL(evaluation.url, evaluation.description || "Évaluation")}</div>
					<div>
						${this.noteColorisee(evaluation.note.value)}
						${this.microBarre(evaluation.note)}
						<em>Coef.&nbsp;${evaluation.coef}</em>
					</div>`;
			if(config.histogramme) {
				output += `
					<button type=button class=btn_histogramme aria-label="Afficher l'histogramme des notes de la promotion">
						<svg pathLength="100" xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 20 20" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 20v-6M6 20V10M18 20V4"/></svg>
					</button>`;
			}
			output += `
					<div class=complement>
						<div>Coef</div><div>${evaluation.coef}</div>
						<div>Max. promo.</div><div>${evaluation.note.max}</div>
						<div>Moy. promo.</div><div>${evaluation.note.moy}</div>
						<div>Min. promo.</div><div>${evaluation.note.min}</div>
						${Object.entries(evaluation.poids).map(([UE, poids]) => {
				return `
								<div>Poids ${UE}</div>
								<div>${poids}</div>
							`;
			}).join("")}
					</div>
					
				</div>
			`;
		})
		return output;
	}

	/********************/
	/* Options          */
	/********************/
	setOptions(options) {
		Object.entries(options).forEach(([option, value]) => {
			if (value === false) {
				this.shadow.children[0].classList.add(option.replace("show", "hide"))
			}
		})
	}


	/********************/
	/* Fonctions d'aide */
	/********************/
	URL(href, content) {
		if (this.config.showURL) {
			return `<a href=${href}>${content}</a>`;
		} else {
			return content;
		}
	}
	civilite(txt) {
		switch (txt) {
			case "M": return "M.";
			case "F": return "Mme";
			default: return "";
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

	ISOToDate(ISO) {
		return ISO.split("-").reverse().join("/");
	}

	noteColorisee(valeur) {
		if (valeur === null || valeur === undefined || valeur === "" || isNaN(valeur)) {
			return valeur;
		}
		return `<span class="${Number(valeur) >= 10 ? "noteOk" : "noteKo"}">${valeur}</span>`;
	}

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
customElements.define('releve-but', releveBUT);
