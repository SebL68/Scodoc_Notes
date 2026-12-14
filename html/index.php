<?php 
	$path = realpath($_SERVER['DOCUMENT_ROOT'] . '/..');
	include_once "$path/includes/default_config.php";
?>
<!DOCTYPE html>
<html lang=fr>
	<head>
		<meta charset="UTF-8">
		<meta name="viewport" content="width=device-width">
		<title>Relevé de notes</title>
		<link rel="manifest" href="manifest.json">
		<link rel="icon" href="/favicon.ico" type="image/x-icon">
		<meta name="theme-color" content="#0084b0">
		<link rel="apple-touch-icon" href="images/icons/192x192.png">
		<style>
			<?php include $_SERVER['DOCUMENT_ROOT']."/assets/styles/global.css"?>
/**********************/
/* Gestion de semestres */
/**********************/
			.studentPic{
				float: left;
				border-radius: 8px;
				width: 52px;
    				margin-right: 16px;
				height: auto;
				object-fit: contain;
			}
			.semestres{
				display: flex;
				flex-wrap: wrap;
				gap: 8px;
				align-items: center;
				margin: 16px 0;
			}
			.semestres>label{
				cursor: pointer;
				margin: 0;
			}
			.semestres input{
				position: absolute;
				opacity: 0;
				pointer-events: none;
			}
			.semestres input:focus-visible+div{
				outline: 2px solid var(--accent);
				outline-offset: 2px;
			}
			.semestres>label>div{
				background: var(--fond-clair);
				border: 1px solid var(--gris-estompe);
				padding: 8px 18px;
				font-size: 16px;
				border-radius: 999px;
				display: flex;
				gap: 8px;
				align-items: baseline;
				white-space: nowrap;
				transition: 0.15s;
			}
			.semestres>label>div:hover{
				border-color: var(--accent);
				color: var(--accent);
			}
			.semestres>label>div>div:nth-child(1){
				font-weight: bold;
			}
			.semestres>label>div>div:nth-child(2){
				font-size: 13px;
				opacity: .7;
			}
			.semestres input:checked+div{
				background: var(--accent);
				border-color: var(--accent);
				color: var(--accent-contenu);
			}
			.semestres input:checked+div>div:nth-child(2){
				color: var(--accent-contenu);
				opacity: .85;
			}

			form{
				text-align: right;
			}
			form>button{
				border: none;
				background: var(--primaire);
				padding: 8px 32px;
				color: var(--primaire-contenu);
				border-radius: 8px;
				cursor: pointer;
			}

			.depMessage{
				display: none;
				background: var(--fond-clair);
				border: 1px solid #CCC;
				margin: 16px 0;
				padding: 8px 32px;
				position: relative;
			}
			.depMessage::before{
				content: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='32' height='32' viewBox='0 0 24 24' fill='%23FFFFFF' stroke='%230099cc' stroke-width='1.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z'%3E%3C/path%3E%3Cpolyline points='22,6 12,13 2,6'%3E%3C/polyline%3E%3C/svg%3E");
				position: absolute;
				top: -8px;
				left: -16px;
				transform: rotate(30deg);
				animation: lettre 2s infinite;
			}
			@keyframes lettre {
				5%, 15% { transform: rotate(0deg); }
				10%, 20% { transform: rotate(60deg); }
				25% { transform: rotate(30deg); }

			}
			.releve{
				margin-bottom: 22px;
			}
/**********************/
/* Zone absences */
/**********************/
			h2{
				background: var(--primaire);
			}
			.absences{
				display: none;
			}
			.absences>div{
				display: grid;
				grid-template-columns: repeat(5, auto);
				gap: 2px;
				padding: 4px;
				overflow: auto;
			}
			.absences>div>div{
				background: var(--fond-clair);
				box-shadow: var(--box-shadow);
				padding: 4px 8px;
				border-radius: 4px;
			}
			.absences>div>.entete{
				background:var(--secondaire);
				color: var(--secondaire-contenu);
			}
			.absences>div>.enseignant{
				text-transform: capitalize;
			}
			.absences>div>.absent{background: #ec7068; color: #FFF;}
			.absences>div>.retard{background: #f3a027; color: #FFF;}
			.absences>div>.justifie{background: var(--secondaire) !important; color: var(--secondaire-contenu);}

			.absences>.toutesAbsences>.absent:before{content:"Absent"}
			.absences>.toutesAbsences>.retard:before{content:"Retard"}
			.absences>.toutesAbsences>.justifie:before{content:"Justifiée"}

			.absences>.totauxAbsences{
				grid-template-columns: repeat(3, auto);
				margin-top: 16px;
			}
			.totauxAbsences>div:nth-child(1){
				background: var(--primaire);
			}
			.depotJustif {
				display: inline-block;
				padding: 8px 16px;
				border-radius: 8px;
				background: #c09;
				text-decoration: none;
				color: #FFF;
			}

/**********************/
/* Mode personnels    */
/**********************/
			.etudiantHide{
				display: none;
			}
			.personnel .eval{
				cursor: initial;
			}
			.personnel .etudiantHide{
				display: block;
				margin: 20px auto 20px auto;
			}
			.etudiantHide>input{
				border: 1px solid #ef5350;
				padding: 20px;
				border-radius: 20px;
				font-size: 18px;
				display: inline-block;
				margin: 10px;
			}
/***************/
/* Histogramme */
/***************/
			/* Le style de l'histogramme est fourni par le composant <releve-but>
			   (style injecté dans la page, hors shadow DOM). */
/*****************/
/* Appréciations */
/*****************/
			.appreciations {
				max-width: 1000px;
				margin-top: 24px;	/* espace avec le bloc situé au-dessus */
				background: var(--fond-clair);
				border: 1px solid var(--gris-estompe);
				border-radius: 16px;
				padding: 16px 32px;
				color: var(--contenu);
			}
			/* Le bouton PDF clôt la zone : aéré après les appréciations ou le message */
			.appreciations + form,
			.depMessage + form {
				margin-top: 24px;
			}
		</style>
		<meta name=description content="Relevé de notes - <?php echo $Config->nom_IUT; ?>">
	</head>
	<body>
		<?php 
			if (file_exists($path.'/config/hook.php')) {  include $path.'/config/hook.php';}
		?>
		<?php 
			$h1 = 'Relevé de notes';
			include $_SERVER['DOCUMENT_ROOT']."/assets/header.php";
		?>
		<main>
			<a href="avatar.php" aria-label="Changer la photo">
				<img alt="Photo de profil" class=studentPic src="data:image/gif;base64,R0lGODlhAQABAAAAACH5BAEKAAEALAAAAAABAAEAAAICTAEAOw==" width=350 height=450>
			</a>
			<p>
				Bonjour <span class=nom></span>.
			</p>
			<p>
				<i>
					Ce relevé de notes est provisoire, il est fourni à titre informatif et n'a aucune valeur officielle.<br>
					La moyenne affichée correspond à la moyenne coefficientée des modules qui ont des notes.
				</i>
			</p>
			<div class=etudiantHide>
				Vous êtes un personnel de l'IUT , <input required list=etudiants name=etudiant placeholder="Choisissez un étudiant" onchange="loadSemesters(this);this.blur()">
				<datalist id=etudiants></datalist>
			</div>
			<div class=semestres></div>
			<div class="depMessage">
				<b>Message de votre département</b>
				<div></div>
			</div>

			<div class=releve></div>
			<div class="absences">
				<h2>Rapport d'absences</h2>
				<p><i class=message_rapport_absences>
				Les causes de l’absence doivent être notifiées par écrit à l'aide d'un justificatif dans les 48 heures à compter du début de l’absence au secrétariat du département. Voir règlement intérieur pour les motifs légitimes d'absence.
				</i></p>
				<a class=depotJustif href="absences/justifications.php">
					<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#ffffff" stroke-width="1.5" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4M10 17l5-5-5-5M13.8 12H3"/></svg>
					Dépôt d'un justificatif d'absences
				</a>
				<div class=toutesAbsences></div>
				<h3>Totaux</h3>
				<i>Chaque département peut décider d'un malus en fonction des absences injustifiées.
				</i>
				<div class=totauxAbsences></div>
			</div>

			<hr>
			<small>Ce site utilise deux cookies permettant l'authentification au service et une analyse statistique anonymisée des connexions ne nécessitant pas de consentement selon les règles du RGPD.</small><br>
			<small>Application réalisée par Sébastien Lehmann, enseignant MMI à l'IUT de Mulhouse - <a href="maj.php?-no-sw">version <?php echo $Config->passerelle_version; ?></a> - <a href="https://github.com/SebL68/Scodoc_Notes">code source</a></small>
		</main>

		<div class=auth>
			Authentification en cours ...
		</div>

		<script>
			/**************************/
			/* Service Worker pour le message "Installer l'application" et pour le fonctionnement hors ligne PWA
			/**************************/		
			if('serviceWorker' in navigator){
				navigator.serviceWorker.register('sw.js');
			}
		</script>
		<script src="assets/js/theme.js"></script>
		<script>window.releveDutCssV = "<?=filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/styles/releve-dut.css')?>";</script>
		<script src="assets/js/releve-dut.js?v=<?=filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/js/releve-dut.js')?>"></script>
		<script>window.releveButCssV = "<?=filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/styles/releve-but.css')?>";</script>
		<script src="assets/js/releve-but.js?v=<?=filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/js/releve-but.js')?>"></script>
		<script>
/**************************/
/* Début
/**************************/
			let nip = "";
			let statut = "";
			let studentDep = "";
			/* Squelette du rapport d'absences : une copie neuve est placée dans le
			   slot du composant à chaque affichage (le bloc statique ne bouge jamais). */
			let modeleAbsences = document.querySelector(".absences").innerHTML;
			document.querySelector("#notes")?.classList.add("navActif");
			<?php
				include "$path/includes/clientIO.php";
			?>
			checkStatut();
/*********************************************/
/* Vérifie l'identité de la personne et son statut
/*********************************************/			
			async function checkStatut(){
				let data = await fetchData("dataPremièreConnexion");

				nip = data.auth.session;
				statut = data.auth.statut;

				document.querySelector(".studentPic").src = "services/data.php?q=getStudentPic";
				let auth = document.querySelector(".auth");
				auth.style.opacity = "0";
				auth.style.pointerEvents = "none";

				if(data.auth.statut >= PERSONNEL){
					loadStudents(data.etudiants);
					let etudiant = (window.location.search.match(/ask_student=([a-zA-Z0-9._@-]+)/)?.[1] || "");
					if(etudiant){
						let input = document.querySelector("input");
						input.value = etudiant;
						loadSemesters(input);
					}
				} else {
					let choisi = feedSemesters(data.semestres);
					let recent = data.semestres[data.semestres.length-1].formsemestre_id;
					if(choisi == recent){
						await showReportCards(data, recent, data.auth.session);
						feedAbsences(data);
					} else {
						afficherSemestre(choisi);
					}
				}
				if(!config.etudiant_modif_photo) {
					document.querySelector("main>a").href = "#";
				}
				if(data.envoiDonneesVersion) {
					let url = "https://notes.iutmulhouse.uha.fr/services/getOthersData.php?";
					url += "name=" + location.host;
					url += "&passerelle_version=" + config.passerelle_version;
					url += "&acces_enseignants=" + config.acces_enseignants;
					url += "&module_absences=" + config.module_absences;
					url += "&data_absences_scodoc=" + config.data_absences_scodoc;
					url += "&autoriser_justificatifs=" + config.autoriser_justificatifs;

					fetch(url);
				}
			}
/*********************************************/
/* Fonction pour les personnels 
	Charge la liste d'étudiants pour en choisir un
/*********************************************/
			function loadStudents(data){
				let output = "";
				data.forEach(function(e){
					output += `<option value='${e[0]}'>${e[1]}</option>`;
				});
				
				document.querySelector("#etudiants").innerHTML = output;
			}
			
/*********************************************/
/* Charge les semestres d'un étudiant
	Paramètre étudiant pour un personnel qui en choisit un
/*********************************************/
			async function loadSemesters(input = ""){
				if(input){
					nip = input.value;
				}				
				let data = await fetchData("semestresEtudiant" + (input ? "&etudiant=" + nip : ""));
				let choisi = feedSemesters(data);
				afficherSemestre(choisi);
			}
			
			function feedSemesters(data){
				let output = document.querySelector(".semestres");
				output.innerHTML = "";
				dep = data[data.length-1].titre;

				/* Semestre à afficher : celui choisi la dernière fois (mémorisé), ou le plus récent */
				let cle = "semestreChoisi:" + nip;
				let memorise = localStorage.getItem(cle);
				let choisi = data.find(e => e.formsemestre_id == memorise) || data[data.length-1];

				for(let i=data.length-1 ; i>=0 ; i--){
					let label = document.createElement("label");
					
					let input = document.createElement("input");
					input.type = "radio";
					input.name = "semestre";
					input.value = data[i].formsemestre_id;
					if(choisi.formsemestre_id == data[i].formsemestre_id){
						input.checked = true;
					}

					/* Année raccourcie : "2024-2025" -> "24/25" */
					let annee = String(data[i].annee_scolaire || "").match(/(\d{2})(\d{2})\s*-\s*(\d{2})(\d{2})/);
					let anneeCourte = annee ? annee[2] + "/" + annee[4] : (data[i].annee_scolaire || "");

					let vignette = document.createElement("div");
					vignette.title = `${data[i].titre} ${data[i].annee_scolaire || ""} - Semestre ${data[i].semestre_id}`;
					vignette.innerHTML = `
						<div>S${data[i].semestre_id}</div>
						<div>${anneeCourte}</div>
					`;
					vignette.dataset.semestre = data[i].formsemestre_id;

					/* Chargement au clic sur la puce ou au clavier (Espace/flèches sur le radio) */
					input.addEventListener("change", function(){
						localStorage.setItem(cle, vignette.dataset.semestre);
						getReportCards.call(vignette);
					});

					label.appendChild(input);
					label.appendChild(vignette);
					output.appendChild(label);
				}

				if(statut >= 20){
					let url = window.location.origin + "/?ask_student=" + nip;
					let div = document.createElement("div");
					div.innerHTML = `<div style="width:100%; margin: 8px;">Lien pour accéder directement aux relevés : <a href=${url}>${url}</a></div>`;
					output.appendChild(div);
				}

				return choisi.formsemestre_id;
			}

			function afficherSemestre(id){
				let input = [...document.querySelectorAll(".semestres input[name=semestre]")].find(i => i.value == id);
				if(input) {
					input.checked = true;
					input.dispatchEvent(new Event("change"));
				}
			}

/*********************************************/
/* Récupère et affiche le relevé de notes
/*********************************************/
			async function getReportCards(){
				let semestre = this.dataset.semestre;
				let data = await fetchData("relevéEtudiant&semestre=" + semestre + ((nip && statut >= PERSONNEL) ? ("&etudiant=" + nip) : ""));

				await showReportCards(data, semestre);
				feedAbsences(data);
			}	

			async function showReportCards(data, semestre){
				dep = data.relevé.etudiant.dept_acronym || data.relevé.etudiant.photo_url.split("/")[2];
				if(!data.relevé.date) { return; } // Les données ne sont pas publiées pour ce département (option passerelle).

				/* Message du département : intégré à l'onglet "Infos générales" pour un
				   relevé publié (BUT comme DUT), sinon affiché dans la zone statique
				   au-dessus du relevé. */
				let message = await fetchData("getReportPageMessage&dep=" + dep);
				// Les retours à la ligne sont enregistrés en <br> (page admin) : on les remet en \n pour innerText
				message.message = message.message.replaceAll("<br>", "\n");
				let remplirMessageStatique = () => {
					if(message.message) {
						let zoneMessage = document.querySelector(".depMessage");
						zoneMessage.style.display = "block";
						zoneMessage.querySelector("div").innerText = message.message;
					}
				};

				if(data.relevé.publie == false){
					document.querySelector(".releve").innerHTML = "<h2 style='background: #90c;'>" + data.relevé.message + "</h2>";
					remplirMessageStatique();
				}else if(data.relevé.type == "BUT"){
					let output = "";

					if(config.releve_PDF && (config.liste_dep_publi_PDF == "" || config.liste_dep_publi_PDF.split(",").includes(dep))) {
						output = `
						<form action="services/bulletin_PDF.php?type=BUT&sem_id=${semestre}&etudiant=${nip}" target="_blank" method="post">
							<button type="submit">Télécharger le relevé au format PDF</button>
						</form>`;

					}
					let footer = "";
					if (data.relevé.appreciation 
						&& data.relevé.appreciation.length>0 
						&& config.liste_dep_affichage_appreciations.split(",").includes(dep)){
						footer = `
						<div class="appreciations">
							<h3>Appréciations</h3>`;
						data.relevé.appreciation.forEach(app => {
							footer += `
							<p>${app.comment}</p>`;
						});
						footer += `
						</div>`;
					}
					document.querySelector(".releve").innerHTML = `<releve-but tabs semestre-id="${semestre}"></releve-but>`;

					let releve = document.querySelector("releve-but");
					releve.config = {
						showURL: false
					}
					releve.showData = data.relevé;
					releve.shadowRoot.children[0].classList.add("hide_abs");

					/* Styles différent de Scodoc */
					let styles = document.createElement('link');
					styles.setAttribute('rel', 'stylesheet');
					styles.setAttribute('href', 'assets/styles/releve-but-custom.css?v=<?=filemtime($_SERVER['DOCUMENT_ROOT'].'/assets/styles/releve-but-custom.css')?>');
					releve.shadowRoot.appendChild(styles);
					<?php if(file_exists("$path/config/releve-but-local.css") == true){ ?>
					/* Styles locaux */
					styles = document.createElement('style');
					styles.innerText = `<?php include("$path/config/releve-but-local.css"); ?>`;
					releve.shadowRoot.appendChild(styles);
					<?php } ?>

					/* Contenus projetés dans les onglets (slots du composant) :
					   "Infos générales" (message département, PDF, appréciations) */
					let slotInfos = document.createElement("div");
					slotInfos.setAttribute("slot", "infos-extra");
					slotInfos.innerHTML = (message.message ? `<div class="depMessage" style="display:block"><b>Message de votre département</b><div></div></div>` : "") + footer + output;
					if(message.message) {
						slotInfos.querySelector(".depMessage>div").innerText = message.message;
					}
					releve.appendChild(slotInfos);

					/* Rapport d'absences : copie neuve du squelette projetée dans
					   l'onglet "Absences" (le bloc statique de la page reste en place) */
					let blocAbsences = document.createElement("div");
					blocAbsences.className = "absences";
					blocAbsences.innerHTML = modeleAbsences;
					blocAbsences.setAttribute("slot", "rapport-absences");
					releve.appendChild(blocAbsences);
					
					if(!document.body.classList.contains("personnel")){
						document.querySelector(".nom").innerText = data.relevé.etudiant.prenom.toLowerCase();
						releve.shadowRoot.querySelector(".studentPic").src = "services/data.php?q=getStudentPic";
					} else {
						releve.shadowRoot.querySelector(".studentPic").src = "services/data.php?q=getStudentPic&nip=" + nip;
					}
				} else {
					let output = "";

					if(config.releve_PDF && (config.liste_dep_publi_PDF == "" || config.liste_dep_publi_PDF.split(",").includes(dep))) {
						output = `
						<form action="services/bulletin_PDF.php?type=DUT&sem_id=${semestre}&etudiant=${nip}" target="_blank" method="post">
							<button type="submit">Télécharger le relevé au format PDF</button>
						</form>`;

					}
					let footer = "";
					if (data.relevé.appreciation
						&& data.relevé.appreciation.length>0
						&& config.liste_dep_affichage_appreciations.split(",").includes(dep)){
						footer = `
						<div class="appreciations">
							<h3>Appréciations</h3>`;
						data.relevé.appreciation.forEach(app => {
							footer += `
							<p>${app.comment}</p>`;
						});
						footer += `
						</div>`;
					}
					document.querySelector(".releve").innerHTML = `<releve-dut tabs semestre-id="${semestre}"></releve-dut>`;

					let releve = document.querySelector("releve-dut");
					releve.showData = [data.relevé, semestre, nip];

					/* Contenus projetés dans les onglets (slots du composant) :
					   "Infos générales" (message département, PDF, appréciations) */
					let slotInfos = document.createElement("div");
					slotInfos.setAttribute("slot", "infos-extra");
					slotInfos.innerHTML = (message.message ? `<div class="depMessage" style="display:block"><b>Message de votre département</b><div></div></div>` : "") + footer + output;
					if(message.message) {
						slotInfos.querySelector(".depMessage>div").innerText = message.message;
					}
					releve.appendChild(slotInfos);

					/* Rapport d'absences : copie neuve du squelette projetée dans
					   l'onglet "Absences" (le bloc statique de la page reste en place) */
					let blocAbsences = document.createElement("div");
					blocAbsences.className = "absences";
					blocAbsences.innerHTML = modeleAbsences;
					blocAbsences.setAttribute("slot", "rapport-absences");
					releve.appendChild(blocAbsences);

					if(!document.body.classList.contains("personnel")){
						document.querySelector(".nom").innerText = data.relevé.etudiant.prenom.toLowerCase();
						releve.shadowRoot.querySelector(".studentPic").src = "services/data.php?q=getStudentPic";
					} else {
						releve.shadowRoot.querySelector(".studentPic").src = "services/data.php?q=getStudentPic&nip=" + nip;
					}
				}
			}

/*********************************************/
/* Affichage des absences
/*********************************************/
			function feedAbsences(data){
				var totaux = {
					justifie: 0,
					absent: 0,
					retard: 0
				};
				let output = "";
				let multiJours = false;

				if(!config.afficher_absences) { return; }
				let depts = config.liste_dep_publi_absences;
				if  (! depts.split(",").includes(dep) && depts != '') { return; }

				/* Bloc ciblé : copie dans le composant (mode BUT) ou bloc statique de la page */
				let bloc = document.querySelector(".absences");

				bloc.querySelector(".message_rapport_absences").innerHTML = config.message_rapport_absences;
				bloc.style.display = "block";
				/* Le rapport est bien affiché : rendre l'onglet correspondant visible */
				document.querySelector("releve-but, releve-dut")?.afficherOnglet?.("absences");

				if(config.autoriser_justificatifs && config.liste_dep_ok_justificatifs.split(",").includes(dep)) {
					bloc.querySelector(".depotJustif").href += "?nip=" + nip;
				} else {
					bloc.querySelector(".depotJustif").style.display = "none";
				}

				if(Object.entries(data.absences).length){
					/* Tri des dates : de la plus récente à la plus ancienne
					   (le format YYYY-MM-DD se trie alphabétiquement) */
					const datesTriees = Object.keys(data.absences).sort().reverse();
					datesTriees.forEach(date=>{
						/* Tri des créneaux par heure de début */
						const absencesTriees = data.absences[date].sort((a,b)=> a.debut - b.debut);
						absencesTriees.forEach(absence=>{
							if(absence.statut == "present"){
								return;
							}
							if(absence.justifie == true || absence.justifie == "true"){
								totaux.justifie += absence.fin - absence.debut;
							}else{
								if(absence.statut == "retard") {
									totaux[absence.statut] += 1;
								} else {
									totaux[absence.statut] += absence.fin - absence.debut;
								}
								
							}
							if(absence.dateFin && date != absence.dateFin){
								var outputDate = date.split("-").reverse().join("/") 
												+ " - " 
												+ absence.dateFin.split("-").reverse().join("/");
								multiJours = true;
							} else {
								var outputDate = date.split("-").reverse().join("/");
							}
							output += `
								<div>${outputDate}</div> 
								<div>${floatToHour(absence.debut)} - ${floatToHour(absence.fin)}</div>
								<div>${getMatiere(data, absence.matiereComplet)}</div>
								<div class=enseignant>${absence.enseignant.split('@')[0].split(".").join(" ")}</div>
								<div class="${(absence.justifie === true || absence.justifie === "true" ) ? "justifie" : absence.statut}"></div>
							`;
						})
					})
				} else {
					output = `
						<div>/</div> 
						<div>/</div>
						<div>/</div>
						<div>/</div>
						<div>/</div>
					`
				}
				
				bloc.querySelector(".toutesAbsences").innerHTML = `
					<div class=entete>Date</div> 
					<div class=entete>Heures</div>
					<div class=entete>Matière</div>
					<div class=entete>Enseignant</div>
					<div class=entete>Statut</div>
				` + output;

				/* Totaux */
				if(multiJours) {
					bloc.querySelector(".totauxAbsences").style.display = "none";
				} else {
					if(data.totauxAbsences) {	// totaux de Scodoc
						let txtType = {
							heure: "h",
							demi: " demi-journée(s)",
							journee: " journée(s)",
							compte: ""
						}
						/* Métrique fixée par Scodoc (préférence assi_metrique) :
						   le relevé en renvoie le libellé, on en déduit la clé à
						   lire dans les totaux (l'API en renvoie toutes). */
						let metrique = {
							"Heure(s)": "heure",
							"Journée(s)": "journee",
							"1/2 Jour.": "demi"
						}[data.relevé?.semestre?.absences?.metrique] ?? "compte";

						let totAbsent = data.totauxAbsences.absent.non_justifie[metrique];
						let totJustifie = data.totauxAbsences.absent.justifie[metrique];

						var txtJustifie = totJustifie + txtType[metrique];
						var txtAbsent = totAbsent + txtType[metrique];
					} else {	// Totaux calculés
						var txtJustifie = floatToHour(totaux.justifie);
						var txtAbsent = floatToHour(totaux.absent);
					}

					bloc.querySelector(".totauxAbsences").style.display = "grid";
					bloc.querySelector(".totauxAbsences").innerHTML = `
						<div class="entete justifie">Nombre justifiées</div>
						<div class="entete absent">Nombre injustifiées</div>
						<div class="entete retard">Nombre retards</div>

						<div>${txtJustifie}</div>
						<div>${txtAbsent}</div>
						<div>${totaux.retard}</div>
					`;
				}
				
			}

			function getMatiere(data, txt) {
				if(Number.isInteger(txt)) {
					let matiere = Object.entries({...data.relevé.ressources, ...data.relevé.saes}).find(e => {
						return e[1].id == txt;
					});
					if(!matiere) {
						return "-";
					}
					return matiere[0] + ' - ' + matiere[1].titre;
				} else {
					return txt || "-";
				}
			}

			function floatToHour(heure){
				return Math.floor(heure) + "h"+ ((heure%1*60 < 10)?"0"+Math.round(heure%1*60) : Math.round(heure%1*60))
			}
		</script>
	
		<?php 
			include "$path/config/analytics.php";
		?>

<!-- ----------------------------------------------------------------- -->
<!--               Fait avec beaucoup d'amour par                      -->
<!--	   Sébastien Lehmann et Denis Graef - enseignant MMI           -->
<!--																   -->
<!--         Merci à Alexandre Kieffer et Bruno Colicchio.             -->
<!-- ----------------------------------------------------------------- -->
	</body>
</html>
