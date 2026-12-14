<?php
/***********************************************************************************************/
/* Gère la communication des données entre le client (typiquement le navigateur) et le serveur */
/***********************************************************************************************/

	if(isset($_GET['q']) && $_GET['q'] != 'cleanStudentPic'){ // Pour autoriser du stream de data
		ob_start("ob_gzhandler");
	}
	header('Access-Control-Allow-Origin: *');
	header('Access-Control-Allow-Credentials: true');
	header('Access-Control-Allow-Headers: Authorization');
	header('Content-type:application/json');
	header('X-Content-Type-Options: nosniff');

	error_reporting(0);
	ini_set('display_errors', '0');

/* Debug */
	/*error_reporting(E_ALL);
	ini_set('display_errors', '1');*/

	$path = realpath($_SERVER['DOCUMENT_ROOT'] . '/..');

	require_once "$path/includes/default_config.php";
	require_once "$path/includes/admin.class.php";
	require_once "$path/includes/user.class.php";
	require_once "$path/includes/annuaire.class.php";
	require_once "$path/includes/".$Config->service_annuaire_class;	// Class Service_Annuaire
	require_once "$path/includes/".$Config->scheduler_class;		// Class Scheduler
	require_once "$path/includes/".$Config->service_data_class;		// Class service_data - typiquement Scodoc
	require_once "$path/includes/analytics.class.php";

	if($Config->data_absences_scodoc) {
		require_once "$path/includes/absences.scodoc.class.php";
	} else {
		require_once "$path/includes/absences.class.php";
	}

	if($Config->multi_scodoc && !isset($_COOKIE['composante'])) {
		returnError("Veuillez choisir une composante.");
	}

	$user = new User();

/*******************************/
/* Mise en maintenance du site */
/*******************************/
	//if($user->getId() != 'sebastien.lehmann@uha.fr') returnError('Site en cours de maintenance ...');

/******************************************
 * 
 * API disponible
 * 
 * 
	0	get donnéesAuthentification :
	Retourne les données de l'utilisateur : son identifiant et son statut (étudiant ou personnel)
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=donnéesAuthentification

	0	get listeEtudiants :
	Liste tous les étudiants de l'annuaire
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=listeEtudiants

	0	get semestresDépartement : 
	Liste des semestres actifs d'un département
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=semestresDépartement&dep=MMI

	0	get listeEtudiantsSemestre : 
	Liste les étudiants d'un semestre
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=listeEtudiantsSemestre&dep=MMI&semestre=871

	0	get listesEtudiantsDépartement : 
	Liste les étudiants d'un département
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=listesEtudiantsDépartement&dep=MMI

	0	get semestresEtudiant :
	Liste les identifiants semestres qu'un étudiant a suivi
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=semestresEtudiant&etudiant=123456

	0	get relevéEtudiant :
	Relevé de note de l'étudiant au format JSON
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=relevéEtudiant&semestre=SEM8871&etudiant=alexandre@uha.fr
	
	0	get histosSemestre :
	Répartition des moyennes de la promotion pour un semestre (semestre, UE, ressources/SAÉ)
	D'après les moyennes officielles Scodoc (bulletin + resultats) - deux appels, sans cache
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=histosSemestre&semestre=871
	
	0	get modules :
	Récupère les modules d'un semestre
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=modules&semestre=871
	
	0	get listeDépartements :
	Récupère les UE et les modules d'un semestre
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=listeDépartements

	0	get dataPremièreConnexion :
	Récupère les données d'authentification, les semestres et le premier relevé (évite de faire 3 requêtes)
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=dataPremièreConnexion

	0	set setAbsence :
	Change l'absence d'un étudiant
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=setAbsence&dep=MMI&semestre=743&matiere=M4101&etudiant=fares.abdelkrim@uha.fr&date=2021-01-30&creneau=18&statut=absent

	0	set getAbsence :
	Récupère les absences d'un étudiant ou des étudiants d'un semestre complet
	Ne pas transmettre le GET étudiant pour obtenir tout le semestre
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=getAbsence&dep=MMI&semestre=743&etudiant=fares.abdelkrim@uha.fr


	0	get listeVacataires :
	Récupère la liste des vacataires d'un département
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=listeVacataires&dep=MMI

	0	set modifVacataire :
	Enregistre l'id et le nom d'un vacataire existant ou nouveau dans un département
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=modifVacataire&dep=MMI&ancienId=ancien.nom@uha.fr&nouveauId=nouveau.nom@uha.fr&nouveauName=NomNouveau
			
	0	set supVacataire :
	Supprime l'enregistrement (id et name) d'un vacataire existant dans un département
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=supVacataire&dep=MMI&id=prenom.nom@uha.fr


	0	get listeAdministrateurs :
	Récupère la liste des administrateurs d'un département
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=listeAdministrateurs&dep=MMI

	0	set modifAdministrateur :
	Enregistre l'id et le nom d'un administrateur existant ou nouveau dans un département
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=modifAdministrateur&dep=MMI&ancienId=ancien.nom@uha.fr&nouveauId=nouveau.nom@uha.fr&nouveauName=NomNouveau
			
	0	set supAdministrateur :
	Supprime l'enregistrement (id et name) d'un administrateur existant dans un département
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=supAdministrateur&dep=MMI&id=prenom.nom@uha.fr

	0	set updateLists :
	Met les listes des utilisateurs à jour à partir du serveur d'annuaire
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=updateLists

	0	set setUpdateLists :
	Configure le gestionnaire de tâches pour la mise à jour automatique des listes d'utilisateurs à partir du serveur d'annuaires
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=setUpdateLists

	0	set setStudentPic :
	Enregistre la photo d'un étudiant - les données sont transmise comme un fichier
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=setStudentPic

	0	get getStudentPic :
	Récupère la photo d'un étudiant - sortie sous la forme d'une image
	Un personnel ou plus peut récupéréer la photo de n'importe quel étudiant en paramètre GET
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=getStudentPic&nip=20222123

	0	set deleteStudentPic :
	Supprime la photo d'un étudiant
			Exemple : https://notes.iutmulhouse.uha.fr/services/data.php?q=deleteStudentPic

*******************************/

	if(isset($_GET['q'])){

		sanitize($_GET['q']);

		switch($_GET['q']){

			case 'donnéesAuthentification':
				$output = [
					'session' => $user->getId(),
					'name' => $user->getName(),
					'statut' => $user->getStatut(),
					'departments' => $user->getDepartements(),
					'config' => ($Config->getConfig)()
				];
				break;

			case 'getStatut':
				if(!isset($_GET['user']) || $_GET['user'] == ""){ break; }
				$output = [
					'statut' => Annuaire::statut($_GET['user'], true)
				];
				break;

			case 'listeEtudiants':
				// Uniquement pour les personnels IUT.
				if($user->getStatut() < PERSONNEL){ returnError(); }
				$Scodoc = new Scodoc();
				$output = $Scodoc->getAllStudents();
				break;

			case 'semestresDépartement':
				if($_GET['dep'] == ''){ returnError(); }
				sanitize($_GET['dep']);
				$Scodoc = new Scodoc();
				checkDepartment($_GET['dep'], $user->getDepartements(), $user->getStatut());
				$output = $Scodoc->getDepartmentSemesters($_GET['dep']);
				break;

			case 'listeEtudiantsSemestre':
				// Uniquement pour les personnels IUT.
				if($user->getStatut() < PERSONNEL){ returnError(); }
				if($_GET['semestre'] == ''){ returnError(); }
				sanitize($_GET['semestre']);
				$Scodoc = new Scodoc();
				$output = $Scodoc->getStudentsInSemester(
					$_GET['semestre']
				); 
				if(isset($_GET['absences']) && $_GET['absences'] == 'true'){
					$output['absences'] = Absences::getAbsence(
						$_GET['semestre']
					);
				}
				break;
			case 'listesEtudiantsDépartement':
				// Uniquement pour les personnels IUT.
				if($user->getStatut() < PERSONNEL){ returnError(); }
				if($_GET['dep'] == ''){ returnError(); }
				sanitize($_GET['dep']);
				checkDepartment($_GET['dep'], $user->getDepartements(), $user->getStatut());
				$Scodoc = new Scodoc();
				$output = $Scodoc->getStudentsListsDepartement($_GET['dep']);
				break;

			case 'semestresEtudiant':
				// Uniquement les personnels IUT peuvent demander le relevé d'une autre personne.
				if($user->getStatut() < PERSONNEL && isset($_GET['etudiant'])){ returnError(); }
				// Si c'est un personnel, on transmet l'étudiant par get, sinon on prend l'identifiant de la session.
				sanitize($_GET['etudiant'] ?? '');
				$Scodoc = new Scodoc();
				$nip = $_GET['etudiant'] ?? $user->getId();
				$output = $Scodoc->getStudentSemesters($nip);
				break;

			case 'relevéEtudiant':
				// Uniquement les personnels IUT peuvent demander le relevé d'une autre personne.
				if($user->getStatut() < PERSONNEL && isset($_GET['etudiant'])){ returnError(); } 
				// Si c'est un personnel, on transmet l'étudiant par get, sinon on prend l'identifiant de la session.
				sanitize($_GET['etudiant'] ?? '');
				sanitize($_GET['semestre']);
				$Scodoc = new Scodoc();

				if($Config->cloisonner_enseignants && $user->getStatut() > ETUDIANT){
					$dep = $Scodoc->getStudentDepartment($_GET['etudiant']);
					checkDepartment($dep, $user->getDepartements(), $user->getStatut());
				}
					
				$nip = $_GET['etudiant'] ?? $user->getId();
				$output = [
					'relevé' => $Scodoc->getReportCards($_GET['semestre'], $nip),
					'absences' => Absences::getAbsence(
						$_GET['semestre'],
						$nip
					) ?? []
				];
				$output['totauxAbsences'] = $Scodoc->getTotalsAbsences($_GET['semestre'], $nip);
				break;

			case 'listeNotes':
				if($_GET['eval'] == ''){ returnError(); }
				sanitize($_GET['eval']);
				if($Config->histogramme != true) {
					returnError("L'histogramme n'est pas activé");
				}
				$Scodoc = new Scodoc();
				$output = $Scodoc->getNotesEval($_GET['eval']);
			break;

			case 'histosSemestre':
				if($_GET['semestre'] == ''){ returnError(); }
				sanitize($_GET['semestre']);
				if($Config->histogramme != true) {
					returnError("L'histogramme n'est pas activé");
				}
				/* nip optionnel : celui de l'étudiant consulté (personnels).
				   Les étudiants ne peuvent passer que le leur ; c'est lui qui
				   fixe le département soumis à la règle de masquage. */
				if(isset($_GET['etudiant'])) {
					sanitize($_GET['etudiant']);
					if($user->getStatut() < PERSONNEL && $_GET['etudiant'] != $user->getId()){ returnError(); }
				}
				$Scodoc = new Scodoc();
				$output = $Scodoc->getHistogrammesSemestre(
					$_GET['semestre'],
					$_GET['etudiant'] ?? $user->getId()
				);
			break;
			
			case 'modules':
				if($user->getStatut() < PERSONNEL ){ returnError(); }
				if($_GET['semestre'] == ''){ returnError(); }
				sanitize($_GET['semestre']);
				$Scodoc = new Scodoc();
				$output = $Scodoc->modules($_GET['semestre']);
				break;

			case 'listeDépartements':
				$Scodoc = new Scodoc();
				$output = $Scodoc->getDepartmentsList();
				break;
			
			case 'dataPremièreConnexion':
				$Scodoc = new Scodoc();
				if($user->getStatut() == ETUDIANT){
					$nip = $user->getId();
					if(!isset($nip)) { returnError(); }
					$semestres = $Scodoc->getStudentSemesters($nip);
					$output = [
						'config' => ($Config->getConfig)(),
						'auth' => [
							'session' => $nip,
							'name' => $user->getName(),
							'statut' => $user->getStatut()
						],
						'semestres' => $semestres,
						'relevé' => $Scodoc->getReportCards(end($semestres)['formsemestre_id'], $nip),
						'absences' => Absences::getAbsence(
							end($semestres)['formsemestre_id'],
							$nip
						) ?? []
					];
					$output['totauxAbsences'] = $Scodoc->getTotalsAbsences(end($semestres)['formsemestre_id'], $nip);
				}else if($user->getStatut() >= PERSONNEL){
					$output = [
						'config' => ($Config->getConfig)(),
						'auth' => [
							'session' => $user->getId(),
							'name' => $user->getName(),
							'statut' => $user->getStatut()
						],
						'etudiants' => $Scodoc->getAllStudents()
					];
				}
				if($Config->envoi_donnees_version) {
					if(envoiDonnees()) {
						$output['envoiDonneesVersion'] = true;
					}
				}
				break;

		/*************************/
			case 'setAbsence':
				if($user->getStatut() < PERSONNEL ){ returnError(); }
				if($user->getStatut() < ADMINISTRATEUR && $_GET['statut'] == 'justifie' ){ returnError(); }

				sanitize($_GET['departement']);
				sanitize($_GET['semestre']);
				//sanitize($_GET['matiere']);
				//sanitize($_GET['matiereComplet']);
				sanitize($_GET['etudiant']);
				sanitize($_GET['date']);
				sanitize($_GET['debut']);
				sanitize($_GET['fin']);
				sanitize($_GET['statut']);
				sanitize($_GET['order']);
				sanitize($_GET['id']);
				sanitize($_GET['idMatiere']);

				if($_GET['etudiant'] == null){
					returnError('Un problème est survenu : étudiant non défini.');
				}
				if($_GET['debut'] == 0){
					returnError('Un problème est survenu : créneau à 0 - pourriez-vous envoyer un mail à sebastien.lehmann@uha.fr pour expliquer comment cette erreur s\'est produite ?');
				}

				$output = Absences::setAbsence(
					$_GET['departement'],
					$user->getName(),
					$_GET['semestre'],
					$_GET['matiere'],
					$_GET['matiereComplet'],
					$_GET['etudiant'],
					$_GET['date'],
					$_GET['debut'],
					$_GET['fin'],
					$_GET['statut'],
					$_GET['order'],
					$_GET['id'],
					$_GET['idMatiere']
				);
				break;

			case 'getAbsence':
				if($user->getStatut() < PERSONNEL ){ returnError(); }
				sanitize($_GET['semestre']);
				sanitize($_GET['etudiant']);
				$output = Absences::getAbsence(
					$_GET['semestre'],
					$_GET['etudiant'] ?? ''
				);
				break;

			case 'setJustifie':
				if($user->getStatut() < ADMINISTRATEUR ){ returnError(); }
				sanitize($_GET['semestre']);
				sanitize($_GET['etudiant']);
				sanitize($_GET['date']);
				sanitize($_GET['debut']);
				sanitize($_GET['fin']);
				sanitize($_GET['justifie']);
				sanitize($_GET['id']);
				$output = Absences::setJustifie(
					$_GET['semestre'],
					$_GET['etudiant'],
					$_GET['date'],
					$_GET['debut'],
					$_GET['fin'],
					$_GET['justifie'],
					$_GET['id']
				);
				break;

			case 'getJustifs':
				if($user->getStatut() >= PERSONNEL ){ 
					sanitize($_GET['nip']);
					$id = $_GET['nip'];
				} else {
					$id = $user->getId();
				}
				$output = Absences::getJustifs($id);
				break;

			case 'sendJustif':
				if($user->getStatut() != ETUDIANT ){ returnError(); }
			
				/* La taille maximale suit php.ini (upload_max_filesize / post_max_size),
					contrôlée aussi côté client via config.max_upload */
				if(!isset($_FILES['file'])) {
					/* Si le corps POST dépasse post_max_size, PHP vide $_POST et $_FILES */
					if(empty($_POST) && $_SERVER['CONTENT_LENGTH'] > 0) {
						returnError('Fichier trop important - taille maximale : ' . iniTailleToHuman($Config->max_upload));
					}
					returnError();
				}
				if($_FILES['file']['error'] === UPLOAD_ERR_INI_SIZE) {
					returnError('Fichier trop important - taille maximale : ' . iniTailleToHuman($Config->max_upload));
				}
				if(empty($_FILES['file']['tmp_name']) || !file_exists($_FILES['file']['tmp_name'])) { returnError(); }
			
				sanitize($_POST['date_debut']);
				sanitize($_POST['date_fin']);
				sanitize($_POST['menstruel'] ?? '');

				/* Validation stricte des dates - le contrôle client peut être contourné :
					format datetime-local (AAAA-MM-JJTHH:MM), date calendaire réelle,
					ordre et durée cohérents */
				$tsDates = [];
				foreach(['date_debut', 'date_fin'] as $champ) {
					if(!preg_match('/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2})$/', $_POST[$champ] ?? '', $matches)
						|| !checkdate((int)$matches[2], (int)$matches[3], (int)$matches[1])
						|| (int)$matches[4] > 23
						|| (int)$matches[5] > 59) {
						returnError('Dates invalides.');
					}
					$tsDates[$champ] = strtotime($_POST[$champ]);
				}
				if($tsDates['date_fin'] <= $tsDates['date_debut']) {
					returnError('La date de fin doit être après la date de début.');
				}
				if($tsDates['date_fin'] - $tsDates['date_debut'] > 31 * 86400) {
					returnError("La durée maximale d'un justificatif est de 31 jours.");
				}

				$Scodoc = new Scodoc();

				$output = $Scodoc->setJustif(
					$user->getId(),
					$_POST['date_debut'],
					$_POST['date_fin'],
					$_POST['menstruel'] ?? false,
					$_FILES['file']
				);
				break;

		/*************************/
			case 'listeVacataires':
				if($user->getStatut() < ADMINISTRATEUR ){ returnError(); }
				sanitize($_GET['dep']);
				$output = Admin::listeUtilisateurs($_GET['dep'], 'vacataires');
				break;

			case 'modifVacataire':
				if($user->getStatut() < ADMINISTRATEUR ){ returnError(); }
				sanitize($_GET['dep']);
				sanitize($_GET['ancienId']);
				sanitize($_GET['nouveauId']);
				sanitize($_GET['nouveauName']);
				$output = Admin::modifUtilisateur(
					$_GET['dep'], 
					'vacataires',
					$_GET['ancienId'], 
					$_GET['nouveauId'],
					$_GET['nouveauName']
				);
				break;

			case 'supVacataire':
				if($user->getStatut() < ADMINISTRATEUR ){ returnError(); }
				sanitize($_GET['dep']);
				sanitize($_GET['id']);
				$output = Admin::supUtilisateur(
					$_GET['dep'],
					'vacataires',
					$_GET['id']
				);
				break;

		/*************************/
			case 'listeAdministrateurs':
				if($user->getStatut() < PERSONNEL ){ returnError(); }
				sanitize($_GET['dep']);
				$output = Admin::listeUtilisateurs($_GET['dep'], 'administrateurs');
				break;

			case 'modifAdministrateur':
				if($user->getStatut() < ADMINISTRATEUR ){ returnError(); }
				sanitize($_GET['dep']);
				sanitize($_GET['ancienId']);
				sanitize($_GET['nouveauId']);
				sanitize($_GET['nouveauName']);
				$output = Admin::modifUtilisateur(
					$_GET['dep'],
					'administrateurs',
					$_GET['ancienId'], 
					$_GET['nouveauId'],
					$_GET['nouveauName']
				);
				break;

			case 'supAdministrateur':
				if($user->getStatut() < ADMINISTRATEUR ){ returnError(); }
				sanitize($_GET['dep']);
				sanitize($_GET['id']);
				$output = Admin::supUtilisateur(
					$_GET['dep'], 
					'administrateurs',
					$_GET['id']
				);
				break;

		/*************************/
			case 'updateLists':
				if($user->getStatut() < SUPERADMINISTRATEUR ){ returnError(); }
				$output = Service_Annuaire::updateLists();
				break;

			case 'setUpdateLists':
				if($user->getStatut() < SUPERADMINISTRATEUR ){ returnError(); }
				$output = Scheduler::setUpdateLists();
				break;

			case 'getAllConfig':
				if($user->getStatut() < SUPERADMINISTRATEUR ){ returnError(); }
				$output = ($Config->getAllConfig)();
				break;

			case 'setConfig':
				if($user->getStatut() < SUPERADMINISTRATEUR ){ returnError(); }
				($Config->setConfig)($_GET['key'], $_GET['value']);
				$output = [
					'resultat' => 'ok'
				];
				break;

		/************************/
		/* Gestion des photos	*/
		/************************/
			case 'setStudentPic':
				if($user->getStatut() < ETUDIANT){ returnError(); }
				if(!$Config->etudiant_modif_photo) { 
					$output = [
						'result' => "Not ok"
					];
					break;
				}
				/* Le fichier doit être une image, sinon contenu arbitraire refusé */
				$tmpName = $_FILES['image']['tmp_name'] ?? '';
				$infoImg = ($tmpName !== '' && is_uploaded_file($tmpName)) ? @getimagesize($tmpName) : false;
				if($infoImg === false){
					returnError("Le fichier envoyé n'est pas une image valide.");
				}
				/* Garde : 25 MP max */
				if($infoImg[0] * $infoImg[1] > 25000000){
					returnError("Image trop grande (25 MP maximum).");
				}
				/* Types autorisés + octets de fin canoniques : rejette aussi les polyglottes
				   (une image valide à laquelle on aurait additionné du HTML/JS) */
				switch($infoImg[2]){
					case IMAGETYPE_JPEG: $fin = 2; $octetsFin = "\xFF\xD9"; break; /* fin EOI */
					case IMAGETYPE_PNG: $fin = 8; $octetsFin = "\x49\x45\x4E\x44\xAE\x42\x60\x82"; break; /* chunk IEND + CRC */
					case IMAGETYPE_GIF: $fin = 1; $octetsFin = "\x3B"; break; /* trailer ';' */
					default: returnError("Format non supporté : JPEG, PNG ou GIF uniquement.");
				}
				if(substr(file_get_contents($tmpName), -$fin) !== $octetsFin){
					returnError("Le fichier envoyé n'est pas une image valide.");
				}
				if(!move_uploaded_file($tmpName, "$path/data/studentsPic/".$user->getId().'.jpg')){
					$output = [
						'result' => "Not ok"
					];
				}else{
					$output = [
						'result' => "OK"
					];
				}
				break;

			case 'getStudentPic':
				if ($user->getStatut() > ETUDIANT && isset($_GET['nip'])) {
					sanitize($_GET['nip']);
					$id = $_GET['nip'];
				} else {
					$id = $user->getId();
				}
				$url = "$path/data/studentsPic/$id.jpg";

				// Image existante
				if(file_exists($url)){ 
					header('Content-type:image/jpeg');
					echo file_get_contents($url);
					return;
				}
				// Methode custom de récupération d'image
				if(method_exists('Config', 'customPic') == true){	
                     Config::customPic($id);
                     return;
                } 

				// Propre image de l'enseignant
				if($user->getStatut() > ETUDIANT && $id == $user->getId()) { 
					header('Content-type:image/svg+xml');
					echo '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 24 24" fill="none" stroke="#0b0b0b" style="background: #fafafa" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>';
					return;	
				}

				$Scodoc = new Scodoc();
				$scoImg = $Scodoc->getStudentPic($id);

				if($scoImg == "" || $scoImg == file_get_contents("$path/html/images/default-scodoc-img.jpeg")) { // Image par défaut de Scodoc ?
					// Affichage de la l'image par défaut de la passerelle
					header('Content-type:image/svg+xml');
					echo '<svg xmlns="http://www.w3.org/2000/svg" width="100" height="100" viewBox="0 0 24 24" fill="none" stroke="#0b0b0b" style="background: #fafafa" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"></path><circle cx="12" cy="7" r="4"></circle></svg>';
					return;	
				}

				file_put_contents("$path/data/studentsPic/$id.jpg", $scoImg);
				header('Content-type:image/jpeg');
				echo $scoImg;
				return;	
				break;

			case 'deleteStudentPic':
				unlink("$path/data/studentsPic/" . $user->getId() . '.jpg');
				$output = [
					'result' => "OK"
				];
				break;

			case 'deletePic':
				if($user->getStatut() < ADMINISTRATEUR ){ returnError(); }
				sanitize($_GET['nip']);
				$file = "$path/data/studentsPic/" . $_GET['nip'] . '.jpg';
				if (file_exists($file)) {
					unlink($file);
				}
				$output = [
					'result' => "OK"
				];
				
				break;

			case 'getAllStudentsPic':
				if($user->getStatut() < SUPERADMINISTRATEUR ){ returnError(); }
				$dir = "$path/data/studentsPic/";
				$output = array_slice(scandir($dir), 3);
				break;

			case 'cleanStudentsPic':
				if($user->getStatut() < SUPERADMINISTRATEUR ){ returnError(); }

				set_time_limit(1800);
				header('Content-Encoding: none');
				header('X-Accel-Buffering: no');
				@apache_setenv('no-gzip', 1);
				@ini_set('zlib.output_compression', 0);
				@ini_set('implicit_flush', 1);
				for ($i = 0; $i < ob_get_level(); $i++) { ob_end_flush(); }
				ob_implicit_flush(1);
				
				$dir = "$path/data/studentsPic/";
				$images = array_slice(scandir($dir), 3);

				$Scodoc = new Scodoc();
				$actualYear = intval(date('Y', time()));

				foreach ($images as $image) {
					$nip = explode('.jpg', $image)[0];
					$semestres = $Scodoc->getStudentSemesters($nip);
					$dernierSem = end($semestres);
					$anneeScolaire = $dernierSem['annee_scolaire'];
					$annee = explode('/', $anneeScolaire)[0];

					$year = intval($annee);
					
					if($actualYear - $year >= 2) {
						$statut = 'supprime';
						unlink("$path/data/studentsPic/" . $image);
					} else {
						$statut = 'conserve';
					}

					$output = [
						'nip' => $nip,
						'statut' => $statut,
						'derniereAnnee' => $year
					];
					echo json_encode($output);
					ob_flush();
					flush();
				}
				die();
				break;

			case 'cleanStudentsPicAll':
				if($user->getStatut() < SUPERADMINISTRATEUR ){ returnError(); }
				$dir = "$path/data/studentsPic/";
				$images = array_slice(scandir($dir), 3);
				foreach ($images as $image) {
					unlink("$path/data/studentsPic/" . $image);
				}
				$output = [ 'result' => "Images supprimées" ];
				break;

		/*****************************************/
		/* Message à afficher sur la page relevé */
		/*****************************************/
			case 'setReportPageMessage':
				if($user->getStatut() < ADMINISTRATEUR ){ returnError(); }
				sanitize($_GET['dep']);
				checkDepartment($_GET['dep'], $user->getDepartements(), $user->getStatut());
				$dep = $_GET['dep'];
				if(!$Config->multi_scodoc) {
					$composante = '';
				} else {
					$composante = $_COOKIE['composante'] . '-';
				}

				$link = "$path/data/messages";
				if(!is_dir($link)) { mkdir($link); }
				$link .= "/$composante$dep.txt";

				$dataLength = file_put_contents($link, $_GET['text']);

				if($dataLength === false) {
					$output = [
						'reponse' => 'NOK'
					];
				} else {
					$output = [
						'reponse' => 'OK'
					];
				}
				
				break;

			case 'getReportPageMessage':
				sanitize($_GET['dep']);
				$dep = $_GET['dep'];
				if(!$Config->multi_scodoc) {
					$composante = '';
				} else {
					$composante = $_COOKIE['composante'] . '-';
				}
				$link = "$path/data/messages/$composante$dep.txt";
				if(file_exists($link)) {
					$message = file_get_contents($link) ?: '';
				} else {
					$message = '';
				}
				
				$output = [
					'message' => $message
				];

				break;
			

		/************************/
		/* Analytics interne	*/
		/************************/
			case 'getAnalyticsData':
				if(isset($_GET['date_from'])) {	sanitize($_GET['date_from']); }
				if(isset($_GET['date_to'])) {sanitize($_GET['date_to']); }

				$output = Analytics::getData(
					$_GET['date_from'] ?? date('Y-m-d'), 
					$_GET['date_to'] ?? date('Y-m-d')
				);
				break;
		}	
		
/*************************************************/

		if($output != ''){
			if(method_exists('Config', 'customOutput') == true){
				$output = Config::customOutput($output);
			}
			echo json_encode($output/*, JSON_PRETTY_PRINT*/);
		}else{
			returnError('Mauvaise requête.');
		}
	}

	function checkDepartment($depQuery, $depUser, $statut) {
		global $Config;
		if($statut >= 40) {
			return true;
		}
		if($Config->cloisonner_enseignants && !in_array($depQuery, $depUser)){
			returnError('Vous ne faites pas partie des utilisateurs de ce département.');
		}
	}

	function sanitize($data, $regex = '/\.\.|\\|\//'){
		/* Nettoyage des entrées */
		if(preg_match($regex, $data)){
			returnError('Données envoyées au serveur non valides - try to hack ?!');
		}
	}

	function returnError($msg = "Vous n'êtes pas un personnel habilité pour accéder à cette ressource."){
		exit(
			json_encode(
				array(
					'erreur' => $msg
				)
			)
		);
	}

/************************************************/
/* Envoi des données de version vers Mulhouse ? */
/************************************************/
	function envoiDonnees(){
		global $path;
		global $Config;

		$dir = $path.'/data/analytics/';
		$file = $dir.'last_data_sent_date.txt';

		if(!file_exists($dir)){
			mkdir($dir, 0774, true);
		}
		
		if(file_exists($file)) {
			if(time() < intval(file_get_contents($file, true)) + 86400) { // On attend 24h
				return false; 
			}
		}
		file_put_contents($file, time());

		return true;
	}
