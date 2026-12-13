<?php 

$path = realpath($_SERVER['DOCUMENT_ROOT'] . '/..');
include_once "$path/includes/default_config.php";

class Scodoc{
	private $ch; // Connexion CURL
	private $tokenPath;

	/***********************************************************/
	/* Initialisation de la connexion et récupération du token */
	/***********************************************************/
	public function __construct(){
		global $Config;
		global $path;

		$this->tokenPath = "$path/includes/token.txt";
		$this->ch = curl_init();
		//$Config->scodoc_url = 'http://192.168.43.67:5000/ScoDoc';

		$options = array(
			CURLOPT_FORBID_REUSE => true,
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_SSL_VERIFYPEER => false,
			CURLOPT_SSL_VERIFYHOST => false,
			CURLOPT_REFERER => $_SERVER['SERVER_NAME'] . '/?passerelle=' . $Config->passerelle_version
		);
		curl_setopt_array($this->ch, $options);

		if(!file_exists($this->tokenPath)) {
			$this->getScodocToken();
		} else {
			$tokenFile = fopen($this->tokenPath, "r");
			$token = fread($tokenFile, 1000);
			fclose($tokenFile);
			$headers = array(
				"Authorization: Bearer $token"
			);
			curl_setopt($this->ch, CURLOPT_HTTPHEADER, $headers);
			curl_setopt($this->ch, CURLOPT_USERPWD, NULL);
		}
	}

	private function getScodocToken() {
		global $Config;

		$options = array(
			CURLOPT_POST => true,
			CURLOPT_URL => $Config->scodoc_url.'/api/tokens',
			CURLOPT_USERPWD => $Config->scodoc_login . ':' . $Config->scodoc_psw,
		);
		$headers = array();
		curl_setopt($this->ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt_array($this->ch, $options);
		curl_setopt($this->ch, CURLOPT_POSTFIELDS, NULL);

		$token = json_decode(curl_exec($this->ch), false)->token ?? '';
		if($token == '') {
			trigger_error('Token non valide', E_USER_ERROR);
		}
		
		$tokenFile = fopen($this->tokenPath, "w");
		fwrite($tokenFile, $token);
		fclose($tokenFile);

		$headers = array(
			"Authorization: Bearer $token"
		);
		curl_setopt($this->ch, CURLOPT_HTTPHEADER, $headers);
		curl_setopt($this->ch, CURLOPT_USERPWD, NULL);
		curl_setopt($this->ch, CURLOPT_POST, false);
	}

	/************************/
	/* Accès à l'API Scodoc */
	/************************/
	private function Ask_Scodoc($url_query, $options = [], $POSTData = null, $dept = null){
		global $Config;
		global $path;
		$scodoc_url = $Config->scodoc_url;
		if($dept) {
            $scodoc_url .= '/'.$dept;
		}
		$data = http_build_query($options);
	
	/* Speed test début */
		if($Config->analyse_temps_requetes){
			$time_start = microtime(true);
		}
	/********************/
	//echo $Config->scodoc_url . "/api/$url_query?$data\r\n";
		curl_setopt($this->ch, CURLOPT_URL, $scodoc_url . "/api/$url_query?$data");
		if($POSTData != null) {
			curl_setopt($this->ch, CURLOPT_POSTFIELDS, $POSTData);
		}

		$response = curl_exec($this->ch);

		if(@json_decode($response)->message == 'Non autorise (logic)') {
			$this->getScodocToken();
			curl_setopt($this->ch, CURLOPT_URL, $scodoc_url . "/api/$url_query?$data");
			if($POSTData != null) {
				curl_setopt($this->ch, CURLOPT_POSTFIELDS, $POSTData);
			}

			$response = curl_exec($this->ch);
		}

	/* Speed test fin */
		if($Config->analyse_temps_requetes){
			$time_end = microtime(true);
			$time = $time_end - $time_start;

			// Enregistrement du temps dans un fichier
			$data = [date('Y-m-d H:i:s'), $url_query, $time];
			$file = $path . '/data/analytics/temps_requetes.csv';
			$fp = fopen($file, 'a');
			fputcsv($fp, $data, ';');
			fclose($fp);
		}
	/******************/

		return $response;
	}

	/*******************************/
	/* getAllStudents()
		Liste de l'ensemble des étudiants courants

		Entrée :
			/

		Sortie :
			[
				["nip 1", "Nom Prénom 1"],
				["nip 2", "Nom Prénom 2"],
				etc.
			]
	*/
	/*******************************/
	public function getAllStudents(){
		$json = json_decode($this->Ask_Scodoc('etudiants/courants'));
		$output = [];
		forEach($json as $value){
			$output[] = [
				$value->code_nip,
				$value->nom . ' ' . ucfirst(mb_strtolower($value->prenom))
			];
		}
		return $output;
	}
	/*******************************/
	/* getDepartmentsList()
	Liste les départements de Scodoc

	Entrées : 
		/

	Sortie :
		[
			"MMI",
			"GEII",
			etc.
		]

	*******************************/
	public function getDepartmentsList(){
		$data = json_decode($this->Ask_Scodoc('departements'));

		if($data != ''){
			$output = [];
			forEach($data as $value){
				if($value->visible) {
					$output[] = [
						'code' => $value->acronym,
						'nom' => $value->dept_name
					];
				}
			}
			
			return $output;
		}else{
			returnError(
				"Impossible de récupérer la liste des départements, vérifiez que Scodoc fonctionne."
			);
		}	
	}

	/*******************************/
	/* getStudentSemesters()
	Liste les identifiants semestres qu'un étudiant a suivi

	Entrée :
		'21800202' 	// numéro étudiant

	Sortie :
		[
			{
				titre: "BUT MMI",
				formsemestre_id: 319,	// code semestre Scodoc
				semestre_id: 3, 		// numéro du semestre
				annee_scolaire: 2022/2023
			}
		]

	*******************************/
	public function getStudentSemesters($nip){
		$data = json_decode($this->Ask_Scodoc('formsemestres/query', ['nip' => $nip]));

		if($data != ''){
			$output = [];
			
			uasort($data, function ($a, $b){
				$a = $a->annee_scolaire . $a->semestre_id;
				$b = $b->annee_scolaire . $b->semestre_id;
				return ($a<$b)?-1:1;
			});

			forEach($data as $value){

				$output[] = [
					'titre' => $value->formation->acronyme,
					'formsemestre_id' => $value->formsemestre_id,
					'semestre_id' => $value->semestre_id,
					'annee_scolaire' => $value->annee_scolaire . '/' . ($value->annee_scolaire+1)
				];
			}
			
			return $output;
		}else{
			returnError(
				"Problème de compte, vous n'êtes pas dans Scodoc ou votre numéro d'étudiant est erroné, si le problème persiste, contactez votre responsable en lui précisant : il y a peut être un .0 à la fin du numéro d'étudiant dans Scodoc."
			);
		}			
	}

	/*******************************/
	/* getReportCards()
	Renvoie les notes d'un étudiants pour un semestre choisi

	Entrée :
			'semestre' : '833', 		// Semestre
			'nip' : '21800202', 		// numéro étudiant
			[format: json ou pdf]		// format de retour
		]

	Sortie :
		// JSON avec les données du relevé de notes.
		// ou PDF du relevé

	*******************************/
	public function getReportCards($semestre, $nip, $format = '', $type = 'BUT') {
		global $Config;

		if($format == 'pdf') {
			if($type == 'BUT') {
				$output = $this->Ask_Scodoc("etudiant/nip/$nip/formsemestre/$semestre/bulletin/butcourt/$format/nosig");
			} else {
				$output = $this->Ask_Scodoc("etudiant/nip/$nip/formsemestre/$semestre/bulletin/long/$format/nosig");
			}
			
			Analytics::add('relevéPDF');
			return $output;
		}

		$output = json_decode($this->Ask_Scodoc("etudiant/nip/$nip/formsemestre/$semestre/bulletin"));

		preg_match('/ScoDoc\/(.+)\/Scolarite/', $output->etudiant->photo_url, $dep);
		$dep = $dep[1];
		if( in_array(
				$dep, 
				explode(',', $Config->liste_dep_masque_notes)
			)
		) {
			$output = (object)[
				'etudiant' => [
					'dept_acronym' => $dep, 
				],
				'ressources' => $output->ressources ?? [],
				'saes' => $output->saes ?? []
			];
			$this->statsModules($output, $semestre, $nip);
			return $output;
		}
		if(isset($output->publie)) {	// Détecte si c'est une réponse normale
			if($output->publie === false){
				$output->message = $Config->message_non_publication_releve;
			}
			else {
				$this->statsModules($output, $semestre, $nip);
			}
			Analytics::add('relevé');
			return $output;
		}
		returnError(
			"Relevé non disponible pour ce semestre, veuillez contacter votre responsable en lui précisant : vérifier si l'export des notes du semestre est autorisé dans Scodoc."
		);
	}

	/*******************************/
	/* statsModules()
	Ajoute à chaque ressource/SAÉ du relevé les statistiques de la promotion,
	déduites des moyennes officielles de Scodoc (formsemestre/<id>/resultats) :
	moyenne promo, rang de l'étudiant, min, max et nombre d'étudiants.
	La moyenne personnelle affichée devient la moyenne officielle Scodoc du
	module (le bulletin ne la fournit pas).
	Modules à moins de 6 étudiants laissés sans statistiques (anonymat,
	seuil identique à getNotesEval). En cas d'échec de l'appel, le relevé
	est renvoyé sans ces statistiques.
	*******************************/
	private function statsModules($bulletin, $semestre, $nip) {
		$modules = array_merge(
			(array)($bulletin->ressources ?? []),
			(array)($bulletin->saes ?? [])
		);
		if(count($modules) == 0) { return; }

		$resultats = json_decode($this->Ask_Scodoc("formsemestre/$semestre/resultats"));
		if(!is_array($resultats)) { return; }

		/* Moyennes officielles par module : [idModule => [etudid => moyenne]].
		   Un module partagé par plusieurs UE apparaît une fois par UE, avec
		   la même moyenne : une seule valeur retenue par étudiant. */
		$parModule = [];
		foreach($resultats as $ligne) {
			$etudiant = (array)$ligne;
			foreach($etudiant as $cle => $valeur) {
				if(preg_match('/^moy_(?:res|sae)_(\d+)_\d+$/', $cle, $matches)
						&& is_numeric($valeur)) {
					$parModule[(int)$matches[1]][(string)($etudiant['etudid'] ?? '')] = (float)$valeur;
				}
			}
		}

		foreach($modules as $module) {
			if(isset($module->moyenne->moy)) { continue; }	// déjà pourvu par Scodoc
			$valeurs = $parModule[(int)($module->id ?? 0)] ?? [];
			if(count($valeurs) < 6) { continue; }			// anonymat

			$moyennes = array_values($valeurs);
			/* Moyenne officielle de l'étudiant requérant, s'il en a une */
			$mienne = null;
			foreach($resultats as $ligne) {
				if(($ligne->code_nip ?? null) == $nip
						&& isset($valeurs[(string)($ligne->etudid ?? '')])) {
					$mienne = $valeurs[(string)$ligne->etudid];
					break;
				}
			}

			$stats = (object)[];
			$value = $module->moyenne->value ?? null;		// fournie par Scodoc (rare)
			if($value === null && $mienne !== null) { $value = sprintf('%.2F', $mienne); }
			if($value !== null) { $stats->value = $value; }
			$stats->moy = sprintf('%.2F', array_sum($moyennes) / count($moyennes));
			$stats->min = sprintf('%.2F', min($moyennes));
			$stats->max = sprintf('%.2F', max($moyennes));
			$stats->total = count($moyennes);
			if($mienne !== null) {
				/* Rang : 1 + nombre de moyennes strictement supérieures
				   (règle vérifiée contre les rangs d'UE affichés par Scodoc) */
				$stats->rang = 1 + count(array_filter($moyennes, fn($v) => $v > $mienne));
			}
			$module->moyenne = $stats;
		}
	}

	/*******************************/
	/* getReportCards()
	Renvoie la liste des notes d'une évaluation

	Entrée :
			'eval' : '833', 		// id de l'évaluation
		]

	Sortie :
		[10, 12, 11, 8]		// liste des notes

	*******************************/
	public function getNotesEval($eval) {
		$list = [];
		$json = json_decode($this->Ask_Scodoc("evaluation/$eval/notes"));

		foreach($json as $eval){
			if(is_float($eval->value)) {
				$list[] = $eval->value / $eval->note_max * 20; // Normalisation des notes sur 20
			}
		}

		if(count($list) < 6) {	// Pas assez d'étudiants pour anonymiser correctement
			$list = ['too low'];
		}

		return $list;
	}

	/*******************************/
	/* getHistogrammesSemestre()
	Renvoie la répartition des moyennes de la promotion pour un semestre,
	aux trois niveaux : semestre, UE et ressources/SAÉ.

	Deux appels à l'API Scodoc, sans cache :
		- le bulletin de l'étudiant requérant : publication, département
		  (règle de masquage) et correspondance code ↔ id des UE / modules ;
		- formsemestre/<id>/resultats : les moyennes que Scodoc calcule
		  officiellement pour chaque étudiant du semestre (moy_gen,
		  moy_ue_<id UE>, moy_res|sae_<id module>_<id UE>), "~" valant
		  « pas de note / non inscrit à cette UE ».
	La répartition utilise donc exactement les valeurs des stats promo
	affichées par Scodoc, sans recalcul depuis les notes brutes.

	Entrée :
			'semestre' : '651', 			// id formsemestre
			'nip' : '22203129'			// étudiant requérant (bulletin + département)

	Sortie :
		[
			'semestre'   => ['buckets' => [21 entiers], 'n' => nb étudiants],
			'ues'        => ['UE6.4' => idem, …],
			'ressources' => ['R6.01' => idem, …],
		]
	Un niveau avec moins de 6 étudiants vaut ['too low'] (anonymat, voir getNotesEval).
	Les départements masquant les notes ne reçoivent que les répartitions de
	ressources (filtrerHistos).

	Un cache fichier d'une heure par semestre évite de rappeler l'API Scodoc
	à chaque clic : la répartition ne dépend pas de l'étudiant, seules les
	distributions sont mises en cache (aucune donnée personnelle).
	*******************************/
	public function getHistogrammesSemestre($semestre, $nip) {
		global $Config;

		$semestre = intval($semestre);

		/* Bulletin : publication, département de l'étudiant (règle de masquage
		   des notes) et correspondance code ↔ id des UE / modules (clés de resultats) */
		$bulletin = json_decode($this->Ask_Scodoc("etudiant/nip/$nip/formsemestre/$semestre/bulletin"));
		if(!isset($bulletin->publie) || $bulletin->publie === false) {
			returnError(
				"Relevé non disponible pour ce semestre, veuillez contacter votre responsable en lui précisant : vérifier si l'export des notes du semestre est autorisé dans Scodoc."
			);
		}
		$dep = preg_match('/ScoDoc\/(.+)\/Scolarite/', $bulletin->etudiant->photo_url ?? '', $matches) ? $matches[1] : '';
		$masque = in_array($dep, explode(',', $Config->liste_dep_masque_notes));

		/* UE et modules du semestre : [code => id]. Les UE capitalisées sont
		   exclues : aucun histogramme ne les concerne (leurs modules n'existent
		   plus dans les évaluations du semestre) */
		$uesIds = [];
		foreach((array)($bulletin->ues ?? []) as $code => $dataUE) {
			if(($dataUE->type ?? 0) == 1) { continue; }		// UE Sport / Bonus : pas de moyenne
			if(isset($dataUE->id)) { $uesIds[(string)$code] = (int)$dataUE->id; }
		}
		$modulesIds = [];
		foreach((array)($bulletin->ressources ?? []) + (array)($bulletin->saes ?? []) as $code => $mod) {
			if(isset($mod->id)) { $modulesIds[(string)$code] = (int)$mod->id; }
		}

		/* Moyennes officielles de toute la promotion en un seul appel :
		   moy_gen, moy_ue_<id UE>, moy_res|sae_<id module>_<id UE> par étudiant ;
		   "~" = pas de note ou non inscrit (exclu de la répartition) */
		$resultats = json_decode($this->Ask_Scodoc("formsemestre/$semestre/resultats"));
		if(!is_array($resultats)) {
			returnError("La répartition des moyennes de la promotion n'est pas disponible pour le moment.");
		}

		$codeParModuleId = array_flip($modulesIds);			// [id => code]
		$valeursSemestre = [];
		$valeursParUE = array_fill_keys(array_keys($uesIds), []);
		$valeursParModule = array_fill_keys(array_keys($modulesIds), []);

		foreach($resultats as $lignee) {
			$etudiant = (array)$lignee;
			if(is_numeric($etudiant['moy_gen'] ?? null)) {
				$valeursSemestre[] = (float)$etudiant['moy_gen'];
			}
			foreach($uesIds as $code => $id) {
				$moyenne = $etudiant["moy_ue_$id"] ?? null;
				if(is_numeric($moyenne)) { $valeursParUE[$code][] = (float)$moyenne; }
			}
			/* Un module appartenant à plusieurs UE apparaît une fois par UE,
			   avec la même moyenne : une seule valeur retenue par étudiant */
			$modulesVus = [];
			foreach($etudiant as $cle => $valeur) {
				if(preg_match('/^moy_(?:res|sae)_(\d+)_\d+$/', $cle, $matches)
						&& isset($codeParModuleId[(int)$matches[1]])) {
					$code = $codeParModuleId[(int)$matches[1]];
					if(isset($modulesVus[$code]) || !is_numeric($valeur)) { continue; }
					$modulesVus[$code] = true;
					$valeursParModule[$code][] = (float)$valeur;
				}
			}
		}

		$output = [
			'semestre' => $this->repartir($valeursSemestre),
			'ues' => [],
			'ressources' => []
		];
		foreach($valeursParUE as $ue => $valeurs) {
			$output['ues'][$ue] = $this->repartir($valeurs);
		}
		foreach($valeursParModule as $code => $valeurs) {
			$output['ressources'][$code] = $this->repartir($valeurs);
		}

		return $this->filtrerHistos($output, $masque);
	}

	/*******************************/
	/* filtrerHistos()
	Départements masquant les notes (liste_dep_masque_notes) : seules les
	répartitions de ressources peuvent être renvoyées, cohéremment avec
	getReportCards qui ne renvoie que ressources/SAÉ pour ces départements.
	*******************************/
	private function filtrerHistos($histos, $masque) {
		if(!$masque) {
			return $histos;
		}
		return [
			'semestre' => ['too low'],
			'ues' => [],
			'ressources' => $histos['ressources'] ?? []
		];
	}

	/*******************************/
	/* repartir()
	Transforme une liste de moyennes en 21 classes (notes entières de 0 à 20).
	Moins de 6 étudiants : ['too low'] (anonymat, voir getNotesEval).
	*******************************/
	private function repartir($valeurs) {
		if(count($valeurs) < 6) {
			return ['too low'];
		}
		$buckets = array_fill(0, 21, 0);
		foreach($valeurs as $v) {
			$buckets[max(0, min(20, (int)floor($v)))]++;
		}
		return ['buckets' => $buckets, 'n' => count($valeurs)];
	}

	/*******************************/
	/* getDepartmentSemesters()
		Liste des semestres actif d'un département

		Entrée :
			$dep : [string] département - exemple : 'MMI'

		Sortie :
			[
				{
					'titre_court' => 'BUT MMI',
					'titre_long' => 'BUT Métiers du Multimédia et de l\'Internet',
					'num' => 2,			// Numéro du semestre
					'id' => 384			// Code semestre Scodoc
				},
				etc.
			]

	*******************************/
	public function getDepartmentSemesters($dep){
		$json = json_decode($this->Ask_Scodoc('departement/' . $dep . '/formsemestres_courants'));

		$output = [];
		foreach($json as $value){
			$output[] = [
				'titre_court' => $value->titre_formation,
				'titre_long' => $value->titre,
				'num' => $value->semestre_id,
				'id' => $value->formsemestre_id
			];
		}
		return $output;
	}

	/*******************************/
	/* getStudentsListsDepartement()
	Liste les étudiants d'un département par semestre actif

	Entrée :
		$dep : [string] département - exemple : 'MMI'

	Sortie :
		[
			{
				'titre': 'Nom du semestre',
				'semestre_id': '132',
				'groupes': ['groupe 1', 'groupe 2', etc.], // Exemple : TP11, TP12, etc.
				'etudiants': [
					{
						'nom': 'nom de l'étudiant',
						'prenom': 'prenom de l'étudiant',
						'groupe': 'groupe 1'
					},
					etc.
				]
			},
			etc. avec les autres semestres d'un département, exemple : 1er année, 2ième année...
		]
		
	*******************************/
	public function getStudentsListsDepartement($dep){
		$dataSEM = $this->getDepartmentSemesters($dep);
		
		$output = [];
		foreach($dataSEM as $value){
			$value = (object) $value;
			$data_students = (object) $this->getStudentsInSemester($value->id);

			$output[] = [
				'titre' => $value->titre_long . ' - semestre ' . $value->num,
				'semestre_id' => $value->id,
				'groupes' => $data_students->groupes,
				'etudiants' =>  $data_students->etudiants
			];
		}
		return $output;
	}

	/*******************************/
	/* getStudentDepartment()
	Récupère le département d'un étudiant à partir de son numéro d'étudiant

	Entrée :
		$nip : [string] numéro d'étudiant - exemple : "21600306"

	Sortie :
		"département" - exemple : "MMI"
	*/
	public function getStudentDepartment($nip){
		$json = json_decode($this->Ask_Scodoc('etudiant/nip/' . $nip));
		return $json->dept_acronym;
	}

	/*******************************/
	/* getStudentsInSemester()
	Liste de tous les étudiants dans un semestre

	Entrées : 
		$dep : [string] département - exemple : MMI
		$sem : [string] code semestre Scodoc - exemple : 171

	Sortie :
		{
			'groupes' => ['groupe 1', 'groupe2', etc.], 
			'etudiants' => [
				{
					'nom' => 'nom de l'étudiant',
					'prenom' => 'prenom de l'étudiant',
					'groupe' => 'groupe de l'étudiant',
					'num_etudiant' => 'numero de l'étudiant',
					'email' => 'email UHA de l'étudiant'
				},
				etc.
			]
		}

	*******************************/
	public function getStudentsInSemester($sem){
		global $Config;
		$json = json_decode(
			$this->Ask_Scodoc("formsemestre/$sem/etudiants/long/query", ['etat' => "I"])
		);

		$groupes = [];
		$output_json = [];
		foreach($json as $value){
			$studentGroups = [];
			foreach($value->groups as $group){
				$partition = $group->partition_name;
				$studentGroups[] = $group->group_name;
				$groupe = $group->group_name;
				$groupes[$partition][] = $groupe;
			}

			$data = [
				'nom' => $value->nom,
				'prenom' => $value->prenom,
				'groupes' => $studentGroups,
				'nip' => $value->code_nip,
				'idcas' => '',
				'date_naissance' => '',
				'boursier' => $value->boursier
				// 'num_ine' => $value->code_ine
			];

			if($Config->doc_afficher_id){ $data['idcas'] = Annuaire::getStudentIdCASFromNumber($value->code_nip); }
			if($Config->doc_afficher_date_naissance){ $data['date_naissance'] = $value->date_naissance; }

			$output_json[] = $data;
		}
		foreach($groupes as &$partition){
			$partition = array_unique($partition);
			sort($partition);
		}

		if(count($groupes ?? []) == 0) {
			$groupes = ['TP' => ['Groupe 1']];
		}
		
		return [
			'groupes' => $groupes, 
			'etudiants' => $output_json
		];
	}

	/*******************************/
	/* modules()
	Liste les modules d'un département + semestre

	Entrées : 
		$sem : [string] code semestre Scodoc - exemple : 871

	Sortie :
		{
			modules: [
				{
					"titre": "nom du module 1",
					"code": "R101" 
				},
				etc.
			],
			[OPTIONNEL] saes: [
				{
					"titre": "nom du module 1",
					"code": "R101" 
				},
				etc.
			],
		},


	*******************************/
	public function modules($sem){
		$json = json_decode(
			$this->Ask_Scodoc("formsemestre/$sem/programme")
		);

		$output_json = [];

		if(count($json->ressources ?? []) > 0){
			$output_json["modules"] = $this->getModulesData($json->ressources);
		} else {
			$output_json["modules"] = $this->getModulesData($json->modules);
		}
		if(count($json->saes ?? []) > 0){
			$output_json["saes"] = $this->getModulesData($json->saes);
		}

		return $output_json;
	}

	private function getModulesData($data){
		$output = [];
		foreach($data as $value){
			$output[] = [
				'titre' => $value->module->titre,
				'code' => $value->module->code,
				'id' => $value->id
			];
		}
		return $output;
	}

	/*******************************/
	/* ()
	Récupère la photo de l'étudiant dans Scodoc

	Entrées : 
		$nip : [int] nip de l'étudiant

	Sortie :
		une photo


	*******************************/
	public function getStudentPic($nip){
		$photo = $this->Ask_Scodoc("etudiant/nip/$nip/photo");
		if(substr($photo, 0, 1) == '<') {
			$photo = "";
		}
		return $photo;
	}

/***********************/
/* API absences Scodoc */
/***********************/

	/*******************************/
	/* createAbsence()
	Créé une nouvelle absence
	*******************************/
	public function createAbsence($dep, $nip, $data){
		return json_decode( $this->Ask_Scodoc("assiduite/nip/$nip/create", [], $data, $dep) );
	}

	/*******************************/
	/* modifAbsence()
	Modifie une absence
	*******************************/
	public function modifAbsence($id, $data){
		return json_decode( $this->Ask_Scodoc("assiduite/$id/edit", [], $data) );
	}

	/*******************************/
	/* deleteAbsence()
	Supprime une absence
	*******************************/
	public function deleteAbsence($data){
		return json_decode( $this->Ask_Scodoc("assiduite/delete", [], $data) );
	}

	/*******************************/
	/* getStudentAbsences()
	Liste les absences d'un étudiant durant un semestre
	*******************************/
	public function getStudentAbsences($sem, $nip){
		return json_decode(
			$this->Ask_Scodoc(
				"assiduites/nip/$nip/query", 
				['formsemestre_id' => $sem])
		) ?? [];
	}

	/*******************************/
	/* getSemesterAbsences()
	Liste les absences de tous les étudiants d'un semestre
	*******************************/
	public function getSemesterAbsences($sem){
		return json_decode( $this->Ask_Scodoc("assiduites/formsemestre/$sem", ['with_justifs' => true]) );
	}

	/*******************************/
	/* getTotalsAbsences()
	Récupère les totaux d'absences d'un étudiant
	*******************************/
	public function getTotalsAbsences($sem, $nip){
		return json_decode(
			$this->Ask_Scodoc(
				"assiduites/nip/$nip/count/query",
				[
					/* split : l'API renvoie toutes les métriques ;
					   celle affichée est choisie côté client d'après
					   la métrique de Scodoc (métrique du relevé). */
					'split' => true,
					'formsemestre_id' => $sem
				]
			) 
		);
	}

	/*******************************/
	/* setJustif()
	Ajout d'une justification d'absence
	*******************************/
	public function setJustif($nip, $debut, $fin, $menstruel = false, $file = null){
		$data = [
			[
				'etat' => ($file) ? 'attente' : 'valide',
				'date_debut' => $debut,
				'date_fin' => $fin,
				'raison' => ($menstruel != false) ? 'Congé menstruel' : ''
			]
		];
		
		$r = json_decode( 
			$this->Ask_Scodoc(
				"justificatif/nip/$nip/create", 
				[], 
				json_encode($data)
			) 
		);

		/* Si Scodoc refuse la création (dates invalides, doublon...),
			on remonte son message au lieu d'échouer sur un accès à une propriété inexistante */
		if(!isset($r->success[0]->message->justif_id)) {
			return [
				'problem' => $r->errors[0]->message ?? 'La création du justificatif a échoué.'
			];
		}


		/*if($menstruel != false && count($r->errors) == 0) {
			return [
				'result' => "OK"
			];
		}*/

		if($file) {
			$parameters = array(
				'files' => new CURLFile($file['tmp_name'], $file['type'], $file['name'])
			);
			$justif_id = $r->success[0]->message->justif_id;
			$r = $this->Ask_Scodoc(
				"justificatif/$justif_id/import", 
				[], 
				$parameters
			);
			if(json_decode($r)->filename) {
				return [
					'result' => "OK"
				];
			}
			return [
				'problem' => "Le justificatif a été créé, mais son fichier n'a pas pu être importé dans Scodoc."
			];
		} else {
			return $r;
		}

	}

	/*******************************/
	/* unsetJustif()
	Supprime un jusitifcatif
	*******************************/
	public function unsetJustif($id){
		return json_decode( $this->Ask_Scodoc('justificatif/delete', [], $id) );
	}

	/*******************************/
	/* getJustifs()
	Récupère les justificatifs d'un étudiant
	*******************************/
	public function getJustifs($nip){
		return json_decode( $this->Ask_Scodoc("justificatifs/nip/$nip/query") );
	}
}
