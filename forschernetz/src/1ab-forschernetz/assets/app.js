(function(){
window.ForscherNetz=function(root,base){
const DICT={de:{lockedNote:"Tötende und gewaltsame Methoden (Fallen, ausgebrachte Lebewesen, Bejagung, Gift) sind nur für angemeldete Nutzer sichtbar und dort orange oder rot markiert.",note:"Die Karte ist maschinell aus Titeln und Abstracts erstellt und nicht von Hand geprüft. Themen und Kurz-Bios sind automatisch abgeleitet und können Fehler enthalten.",search:"Forschende suchen …",searchAria:"Forschende suchen",svgAria:"Netz der Forschenden",backLvl:"← Eine Ebene zurück",zin:"Vergrößern",zout:"Verkleinern",zfitAria:"Ganze Karte anzeigen",zfitTitle:"Ganze Karte",loading:"Lade …",studies:"Studien",researchers:"Forschende",openRead:"frei lesbar",net:"Gesamtnetz",backGroup:"← Zurück zur Gruppe",backNet:"← Zurück zum Gesamtnetz",tipNeuron:(n,m,par)=>`<b>${n}</b>${m} Studien · gehört zu „${par}“<br><i>Klick: Studien ansehen</i>`,tipTheme:(n,cnt,res)=>`<b>${n}</b>${cnt} Studien · ${res} Forschende<br><i>Klick: hineinzoomen</i>`,hint0:"Felder: Methodenklassen von naturnah bis Gift. Kreise: Themengruppen (Größe = Zahl der Studien). Klicken öffnet, Ziehen und Scrollen bewegt und zoomt.",allCountries:"alle Länder",opt1:"ab 1 Studie",opt2:"ab 2 Studien",optN:(n)=>`ab ${n}`,tipRes:(fl,n,m,cc,inst,st)=>`<b>${fl} ${n}</b>${m} Studien · ${cc}<br>${inst}${st?`<br><i>★ ${st} Qualifikationsschrift${st>1?'en':''}</i>`:''}<br><i>Klick: Studien ansehen</i>`,hint1:(n,min,narrow)=>`${n} Forschende gezeigt (Kreisgröße = Zahl der Studien, Buchstaben = Land, ★ = Doktor-/Habilitationsschrift dabei). Mit zwei Fingern (oder +/−) zoomen, dabei erscheinen weitere Namen.${narrow?` Angezeigt werden nur Forschende ab ${min} Studien, die Auswahl oben ändert das.`:''}`,tipCenter:(n,cnt,a,b)=>`<b>${n}</b>${cnt} Studien · ${a} bis ${b}`,tipCo:(n,v,tot)=>`<b>${n}</b>${v} gemeinsame Studien (insgesamt ${tot})<br><i>Klick: Person öffnen</i>`,tipStudy:(st,t,y,j,c,o)=>`<b>${st}${t}</b>${y}${j} · ${c} Zitate<br><i>${o?'frei lesbar':'Verlagsseite'} · Klick: Abstract/Link</i>`,hint2:"Mitte: die Person. Innerer Ring: häufige Mitforschende (anklickbar). Äußerer Ring: ihre Studien nach Jahr, grün = frei lesbar, ★ = Doktor-/Habilitationsschrift. Eine Studie anklicken zeigt Abstract oder Link.",introTitle:"So liest du das Netz",introBody:"Jedes Feld fasst Themengruppen einer Methodenklasse zusammen, von naturnah bis Gift. Jeder Kreis ist eine Themengruppe, je größer, desto mehr Studien. Ein Klick auf eine Gruppe zoomt hinein, ein Klick auf eine Person zeigt ihre Studien, ein Klick auf eine Studie das Abstract oder den Link.",starDoc:"★ Doktor-/Habilitationsschriften",groups:"Gruppen",legend:"★ Doktor- oder Habilitationsschrift (automatisch erkannt), ☆ Master- oder Diplomarbeit. Länder stehen als Zwei-Buchstaben-Kürzel in den Kreisen.",starQual:"★ Qualifikationsschriften",years:(a,b)=>`Jahre ${a} bis ${b}.`,topCountries:" Häufigste Länder: ",topAuthors:"Meistpublizierende",openGroup:"Gruppe öffnen",noInst:"Einrichtung und Land nicht erfasst",bio:(n,cnt,a,b,cit,open,st)=>`<b>Kurz-Bio (automatisch):</b> ${n} erscheint in dieser Liste mit ${cnt} Studien aus den Jahren ${a} bis ${b}, zusammen ${cit} Zitierungen. ${open} Studien sind frei lesbar${st?`, ${st} davon eine Doktor- oder Habilitationsschrift`:''}. Weitere Arbeiten, die nicht in der Liste stehen, sind nicht erfasst.`,themesH:"Themen",studiesH:"Studien",more:(n)=>`mehr anzeigen (${n})`,cites:"Zitate",lab_PDF:"PDF öffnen",lab_Dokument:"Dokument öffnen",lab_Scan:"Scan öffnen",lab_DOI:"Verlagsseite (DOI)",lab_Webseite:"Seite öffnen",lab_def:"Seite öffnen",paywall:"Verlags- oder Bezahlseite",scholar:"Bei Google Scholar suchen",publisher:"Verlagsseite",toMap:"↑ zurück zur Karte",backTo:"← zurück zu ",noAuthor:"Autor nicht erfasst",citedBy:(c)=>`Zitiert von ${c} Arbeiten`,starDoc2:" · Doktor- oder Habilitationsschrift (automatisch erkannt)",starMaster:" · Master-/Diplomarbeit (Qualität offen)",absNote:"Nur der Anfang des Abstracts, maschinell erfasst und nicht ausgewertet.",noAbs:"Kein Abstract erfasst.",absHidden:"Das Abstract wird hier nicht gezeigt, weil die Nutzungsrechte nicht geklärt sind. Es steht auf der Verlagsseite.",noPdf:"Kein freies PDF bekannt. Auf der Verlagsseite kann ein Bezahlzugang nötig sein, bei Google Scholar findet sich manchmal eine freie Kopie.",nobody:"Niemand gefunden",studiesShort:"Studien",colM:"Farbe: Methode",colB:"Farbe: Beitrag zu friedlichen Wegen",ratingNone:"Beitrag zu friedlichen Wegen: noch keine bewertete Studie",ratingLine:(lvl,name,prov,n)=>`Beitrag zu friedlichen Wegen: Stufe ${lvl} von 5 (${name})${prov?', vorläufig':''}, aus ${n} bewerteter Studie${n>1?'n':''}`,ratingNames:["wenig oder nichts", "Idee ohne praktische Belege", "Hinweise oder teilweise Wirkung", "gute Belege, einzelne Lücken", "klar belegt und wirksam"],ratingTitle:"Beitrag zu friedlichen Wegen",ratingHelp:"Die Farbe zeigt den Beitrag einer Person zu friedlichen, gewaltlosen Wegen. Sie wird ausschließlich aus Studien gebildet, die gelesen und bewertet wurden: rot = wenig oder nichts, gelb = Hinweise, grün = klar belegt und wirksam. Grau = noch keine bewertete Studie. Gestrichelt = vorläufig, nur die Zusammenfassung gelesen. Die Bewertung ist eine redaktionelle Einschätzung der Studien und kein Urteil über die Person.",notRated:"nicht bewertet",methodTitle:"Einordnung der Methode",methodHelp:"Die Felder ordnen die Methoden von naturnah bis Gift. Die Einordnung ist die Position dieser Seite und keine Aussage der Studien.",cit:"Zitate",tipThemeX:(n,cnt,res,kn,a,b)=>`<b>${n}</b>${cnt} Studien · ${res} Forschende · ${a} bis ${b}<br>${kn}<br><i>Klick: hineinzoomen</i>`,tipRes2:(fl,n,m,cit,a,b,cc,inst,st,rt)=>`<b>${fl} ${n}</b>${m} Studien · ${cit} Zitate · ${a} bis ${b}<br>${cc?cc+'<br>':''}${inst?inst+'<br>':''}${st?`★ ${st} Qualifikationsschrift${st>1?'en':''}<br>`:''}${rt}<br><i>Klick: Studien ansehen</i>`,statStudies:"Studien",statCites:"Zitate",statYears:"Zeitraum",ratedStudy:"Bewertung dieser Studie: Stufe "},en:{lockedNote:"Lethal and violent methods (traps, released organisms, hunting, poison) are visible to logged-in users only, where they are marked orange or red.",note:"This map was created automatically from titles and abstracts and has not been checked by hand. Topics and short bios are derived automatically and may contain errors.",search:"Search researchers …",searchAria:"Search researchers",svgAria:"Network of researchers",backLvl:"← One level back",zin:"Zoom in",zout:"Zoom out",zfitAria:"Show the whole map",zfitTitle:"Whole map",loading:"Loading …",studies:"studies",researchers:"researchers",openRead:"freely readable",net:"Overview",backGroup:"← Back to the group",backNet:"← Back to the overview",tipNeuron:(n,m,par)=>`<b>${n}</b>${m} studies · belongs to “${par}”<br><i>Click: view studies</i>`,tipTheme:(n,cnt,res)=>`<b>${n}</b>${cnt} studies · ${res} researchers<br><i>Click: zoom in</i>`,hint0:"Fields: method classes from nature-friendly to poison. Circles: topic groups (size = number of studies). Click to open, drag and scroll to move and zoom.",allCountries:"all countries",opt1:"from 1 study",opt2:"from 2 studies",optN:(n)=>`from ${n}`,tipRes:(fl,n,m,cc,inst,st)=>`<b>${fl} ${n}</b>${m} studies · ${cc}<br>${inst}${st?`<br><i>★ ${st} thesis${st>1?'es':''}</i>`:''}<br><i>Click: view studies</i>`,hint1:(n,min,narrow)=>`${n} researchers shown (circle size = number of studies, letters = country, ★ = includes a doctoral or habilitation thesis). Zoom with two fingers (or +/−) to reveal more names.${narrow?` Only researchers with at least ${min} studies are shown, the selection above changes this.`:''}`,tipCenter:(n,cnt,a,b)=>`<b>${n}</b>${cnt} studies · ${a} to ${b}`,tipCo:(n,v,tot)=>`<b>${n}</b>${v} joint studies (${tot} in total)<br><i>Click: open person</i>`,tipStudy:(st,t,y,j,c,o)=>`<b>${st}${t}</b>${y}${j} · ${c} citations<br><i>${o?'freely readable':'publisher page'} · Click: abstract/link</i>`,hint2:"Centre: the person. Inner ring: frequent co-authors (clickable). Outer ring: their studies by year, green = freely readable, ★ = doctoral or habilitation thesis. Click a study to see the abstract or link.",introTitle:"How to read the network",introBody:"Each field groups topic groups by method class, from nature-friendly to poison. Each circle is a topic group, the bigger the more studies. Click a group to zoom in, click a person to see their studies, click a study for the abstract or link.",starDoc:"★ doctoral/habilitation theses",groups:"Groups",legend:"★ doctoral or habilitation thesis (detected automatically), ☆ master or diploma thesis. Countries appear as two-letter codes inside the circles.",starQual:"★ theses",years:(a,b)=>`Years ${a} to ${b}.`,topCountries:" Most frequent countries: ",topAuthors:"Most published",openGroup:"Open group",noInst:"Institution and country not recorded",bio:(n,cnt,a,b,cit,open,st)=>`<b>Short bio (automatic):</b> ${n} appears in this list with ${cnt} studies from ${a} to ${b}, with ${cit} citations in total. ${open} studies are freely readable${st?`, ${st} of them a doctoral or habilitation thesis`:''}. Other works that are not in the list are not covered.`,themesH:"Topics",studiesH:"Studies",more:(n)=>`show more (${n})`,cites:"citations",lab_PDF:"Open PDF",lab_Dokument:"Open document",lab_Scan:"Open scan",lab_DOI:"Publisher page (DOI)",lab_Webseite:"Open page",lab_def:"Open page",paywall:"Publisher or paywall page",scholar:"Search Google Scholar",publisher:"Publisher page",toMap:"↑ back to the map",backTo:"← back to ",noAuthor:"Author not recorded",citedBy:(c)=>`Cited by ${c} works`,starDoc2:" · doctoral or habilitation thesis (detected automatically)",starMaster:" · master or diploma thesis (quality unclear)",absNote:"Only the beginning of the abstract, captured automatically and not evaluated.",noAbs:"No abstract recorded.",absHidden:"The abstract is not shown here because the usage rights are unclear. It is available on the publisher page.",noPdf:"No free PDF known. The publisher page may require payment, Google Scholar sometimes finds a free copy.",nobody:"Nobody found",studiesShort:"studies",colM:"Colour: method",colB:"Colour: contribution to peaceful ways",ratingNone:"Contribution to peaceful ways: no rated study yet",ratingLine:(lvl,name,prov,n)=>`Contribution to peaceful ways: level ${lvl} of 5 (${name})${prov?', provisional':''}, from ${n} rated stud${n>1?'ies':'y'}`,ratingNames:["little or nothing", "idea without practical evidence", "indications or partial effect", "good evidence, some gaps", "clearly proven and effective"],ratingTitle:"Contribution to peaceful ways",ratingHelp:"The colour shows a person’s contribution to peaceful, non-violent ways. It is based only on studies that have been read and rated: red = little or nothing, yellow = indications, green = clearly proven and effective. Grey = no rated study yet. Dashed = provisional, only the summary was read. The rating is an editorial assessment of the studies, not a judgement of the person.",notRated:"not rated",methodTitle:"Classification of the method",methodHelp:"The fields sort methods from nature-friendly to poison. The classification is this site’s position and not a statement of the studies.",cit:"citations",tipThemeX:(n,cnt,res,kn,a,b)=>`<b>${n}</b>${cnt} studies · ${res} researchers · ${a} to ${b}<br>${kn}<br><i>Click: zoom in</i>`,tipRes2:(fl,n,m,cit,a,b,cc,inst,st,rt)=>`<b>${fl} ${n}</b>${m} studies · ${cit} citations · ${a} to ${b}<br>${cc?cc+'<br>':''}${inst?inst+'<br>':''}${st?`★ ${st} thesis${st>1?'es':''}<br>`:''}${rt}<br><i>Click: view studies</i>`,statStudies:"Studies",statCites:"Citations",statYears:"Period",ratedStudy:"Rating of this study: level "},es:{lockedNote:"Los métodos letales y violentos (trampas, organismos liberados, caza, veneno) solo son visibles para usuarios registrados, donde aparecen marcados en naranja o rojo.",note:"El mapa se ha creado automáticamente a partir de títulos y resúmenes y no ha sido revisado a mano. Los temas y las breves biografías se derivan automáticamente y pueden contener errores.",search:"Buscar investigadores …",searchAria:"Buscar investigadores",svgAria:"Red de investigadores",backLvl:"← Un nivel atrás",zin:"Acercar",zout:"Alejar",zfitAria:"Mostrar todo el mapa",zfitTitle:"Todo el mapa",loading:"Cargando …",studies:"estudios",researchers:"investigadores",openRead:"de libre acceso",net:"Vista general",backGroup:"← Volver al grupo",backNet:"← Volver a la vista general",tipNeuron:(n,m,par)=>`<b>${n}</b>${m} estudios · pertenece a «${par}»<br><i>Clic: ver estudios</i>`,tipTheme:(n,cnt,res)=>`<b>${n}</b>${cnt} estudios · ${res} investigadores<br><i>Clic: acercar</i>`,hint0:"Campos: clases de método de cercano a la naturaleza a veneno. Círculos: grupos temáticos (tamaño = número de estudios). Clic para abrir, arrastrar y desplazar para mover y ampliar.",allCountries:"todos los países",opt1:"desde 1 estudio",opt2:"desde 2 estudios",optN:(n)=>`desde ${n}`,tipRes:(fl,n,m,cc,inst,st)=>`<b>${fl} ${n}</b>${m} estudios · ${cc}<br>${inst}${st?`<br><i>★ ${st} tesis</i>`:''}<br><i>Clic: ver estudios</i>`,hint1:(n,min,narrow)=>`${n} investigadores mostrados (tamaño del círculo = número de estudios, letras = país, ★ = incluye tesis doctoral o de habilitación). Con dos dedos (o +/−) se amplía y aparecen más nombres.${narrow?` Solo se muestran investigadores con al menos ${min} estudios, la selección de arriba lo cambia.`:''}`,tipCenter:(n,cnt,a,b)=>`<b>${n}</b>${cnt} estudios · de ${a} a ${b}`,tipCo:(n,v,tot)=>`<b>${n}</b>${v} estudios en común (${tot} en total)<br><i>Clic: abrir persona</i>`,tipStudy:(st,t,y,j,c,o)=>`<b>${st}${t}</b>${y}${j} · ${c} citas<br><i>${o?'de libre acceso':'página de la editorial'} · Clic: resumen/enlace</i>`,hint2:"Centro: la persona. Anillo interior: coautores frecuentes (se pueden pulsar). Anillo exterior: sus estudios por año, verde = de libre acceso, ★ = tesis doctoral o de habilitación. Al pulsar un estudio aparece el resumen o el enlace.",introTitle:"Cómo leer la red",introBody:"Cada campo agrupa grupos temáticos por clase de método, de cercano a la naturaleza a veneno. Cada círculo es un grupo temático, cuanto más grande, más estudios. Un clic en un grupo amplía, un clic en una persona muestra sus estudios y un clic en un estudio el resumen o el enlace.",starDoc:"★ tesis doctorales/de habilitación",groups:"Grupos",legend:"★ tesis doctoral o de habilitación (detectada automáticamente), ☆ trabajo de máster o diploma. Los países aparecen como códigos de dos letras en los círculos.",starQual:"★ tesis",years:(a,b)=>`Años ${a} a ${b}.`,topCountries:" Países más frecuentes: ",topAuthors:"Más publicaciones",openGroup:"Abrir grupo",noInst:"Institución y país no registrados",bio:(n,cnt,a,b,cit,open,st)=>`<b>Breve biografía (automática):</b> ${n} aparece en esta lista con ${cnt} estudios de ${a} a ${b}, con ${cit} citas en total. ${open} estudios son de libre acceso${st?`, ${st} de ellos una tesis doctoral o de habilitación`:''}. Otras obras que no figuran en la lista no están registradas.`,themesH:"Temas",studiesH:"Estudios",more:(n)=>`mostrar más (${n})`,cites:"citas",lab_PDF:"Abrir PDF",lab_Dokument:"Abrir documento",lab_Scan:"Abrir escaneo",lab_DOI:"Página de la editorial (DOI)",lab_Webseite:"Abrir página",lab_def:"Abrir página",paywall:"Página de la editorial o de pago",scholar:"Buscar en Google Scholar",publisher:"Página de la editorial",toMap:"↑ volver al mapa",backTo:"← volver a ",noAuthor:"Autor no registrado",citedBy:(c)=>`Citado por ${c} trabajos`,starDoc2:" · tesis doctoral o de habilitación (detectada automáticamente)",starMaster:" · trabajo de máster o diploma (calidad por aclarar)",absNote:"Solo el comienzo del resumen, captado automáticamente y sin evaluar.",noAbs:"Sin resumen registrado.",absHidden:"El resumen no se muestra aquí porque los derechos de uso no están aclarados. Está en la página de la editorial.",noPdf:"No se conoce un PDF gratuito. La página de la editorial puede requerir pago, en Google Scholar a veces hay una copia gratuita.",nobody:"No se encontró a nadie",studiesShort:"estudios",colM:"Color: método",colB:"Color: aportación a vías pacíficas",ratingNone:"Aportación a vías pacíficas: aún sin estudio valorado",ratingLine:(lvl,name,prov,n)=>`Aportación a vías pacíficas: nivel ${lvl} de 5 (${name})${prov?', provisional':''}, de ${n} estudio${n>1?'s':''} valorado${n>1?'s':''}`,ratingNames:["poco o nada", "idea sin pruebas prácticas", "indicios o efecto parcial", "buenas pruebas, algunas lagunas", "claramente probado y eficaz"],ratingTitle:"Aportación a vías pacíficas",ratingHelp:"El color muestra la aportación de una persona a vías pacíficas y no violentas. Se basa únicamente en estudios leídos y valorados: rojo = poco o nada, amarillo = indicios, verde = claramente probado y eficaz. Gris = aún sin estudio valorado. Discontinuo = provisional, solo se leyó el resumen. La valoración es una apreciación editorial de los estudios y no un juicio sobre la persona.",notRated:"sin valorar",methodTitle:"Clasificación del método",methodHelp:"Los campos ordenan los métodos de cercanos a la naturaleza a veneno. La clasificación es la postura de este sitio y no una afirmación de los estudios.",cit:"citas",tipThemeX:(n,cnt,res,kn,a,b)=>`<b>${n}</b>${cnt} estudios · ${res} investigadores · de ${a} a ${b}<br>${kn}<br><i>Clic: acercar</i>`,tipRes2:(fl,n,m,cit,a,b,cc,inst,st,rt)=>`<b>${fl} ${n}</b>${m} estudios · ${cit} citas · de ${a} a ${b}<br>${cc?cc+'<br>':''}${inst?inst+'<br>':''}${st?`★ ${st} tesis<br>`:''}${rt}<br><i>Clic: ver estudios</i>`,statStudies:"Estudios",statCites:"Citas",statYears:"Periodo",ratedStudy:"Valoración de este estudio: nivel "},fr:{lockedNote:"Les méthodes létales et violentes (pièges, organismes lâchés, chasse, poison) ne sont visibles que pour les utilisateurs connectés, où elles sont marquées en orange ou rouge.",note:"La carte a été créée automatiquement à partir des titres et des résumés et n’a pas été vérifiée à la main. Les thèmes et les courtes biographies sont déduits automatiquement et peuvent contenir des erreurs.",search:"Rechercher des chercheurs …",searchAria:"Rechercher des chercheurs",svgAria:"Réseau de chercheurs",backLvl:"← Un niveau en arrière",zin:"Agrandir",zout:"Réduire",zfitAria:"Afficher toute la carte",zfitTitle:"Toute la carte",loading:"Chargement …",studies:"études",researchers:"chercheurs",openRead:"en libre accès",net:"Vue d’ensemble",backGroup:"← Retour au groupe",backNet:"← Retour à la vue d’ensemble",tipNeuron:(n,m,par)=>`<b>${n}</b>${m} études · appartient à « ${par} »<br><i>Clic : voir les études</i>`,tipTheme:(n,cnt,res)=>`<b>${n}</b>${cnt} études · ${res} chercheurs<br><i>Clic : zoomer</i>`,hint0:"Zones : classes de méthode de proche de la nature à poison. Cercles : groupes thématiques (taille = nombre d’études). Cliquer ouvre, faire glisser et défiler déplace et zoome.",allCountries:"tous les pays",opt1:"à partir de 1 étude",opt2:"à partir de 2 études",optN:(n)=>`à partir de ${n}`,tipRes:(fl,n,m,cc,inst,st)=>`<b>${fl} ${n}</b>${m} études · ${cc}<br>${inst}${st?`<br><i>★ ${st} thèse${st>1?'s':''}</i>`:''}<br><i>Clic : voir les études</i>`,hint1:(n,min,narrow)=>`${n} chercheurs affichés (taille du cercle = nombre d’études, lettres = pays, ★ = thèse de doctorat ou d’habilitation incluse). Avec deux doigts (ou +/−), on zoome et d’autres noms apparaissent.${narrow?` Seuls les chercheurs ayant au moins ${min} études sont affichés, la sélection ci-dessus le modifie.`:''}`,tipCenter:(n,cnt,a,b)=>`<b>${n}</b>${cnt} études · de ${a} à ${b}`,tipCo:(n,v,tot)=>`<b>${n}</b>${v} études en commun (${tot} au total)<br><i>Clic : ouvrir la personne</i>`,tipStudy:(st,t,y,j,c,o)=>`<b>${st}${t}</b>${y}${j} · ${c} citations<br><i>${o?'en libre accès':'page de l’éditeur'} · Clic : résumé/lien</i>`,hint2:"Centre : la personne. Anneau intérieur : coauteurs fréquents (cliquables). Anneau extérieur : ses études par année, vert = en libre accès, ★ = thèse de doctorat ou d’habilitation. Un clic sur une étude affiche le résumé ou le lien.",introTitle:"Comment lire le réseau",introBody:"Chaque zone regroupe des groupes thématiques par classe de méthode, de proche de la nature à poison. Chaque cercle est un groupe thématique, plus il est grand, plus il y a d’études. Un clic sur un groupe zoome, un clic sur une personne montre ses études, un clic sur une étude affiche le résumé ou le lien.",starDoc:"★ thèses de doctorat/d’habilitation",groups:"Groupes",legend:"★ thèse de doctorat ou d’habilitation (détectée automatiquement), ☆ mémoire de master ou de diplôme. Les pays apparaissent sous forme de codes à deux lettres dans les cercles.",starQual:"★ thèses",years:(a,b)=>`Années ${a} à ${b}.`,topCountries:" Pays les plus fréquents : ",topAuthors:"Les plus publiés",openGroup:"Ouvrir le groupe",noInst:"Établissement et pays non renseignés",bio:(n,cnt,a,b,cit,open,st)=>`<b>Courte biographie (automatique) :</b> ${n} apparaît dans cette liste avec ${cnt} études de ${a} à ${b}, pour ${cit} citations au total. ${open} études sont en libre accès${st?`, dont ${st} thèse de doctorat ou d’habilitation`:''}. Les autres travaux qui ne figurent pas dans la liste ne sont pas pris en compte.`,themesH:"Thèmes",studiesH:"Études",more:(n)=>`afficher plus (${n})`,cites:"citations",lab_PDF:"Ouvrir le PDF",lab_Dokument:"Ouvrir le document",lab_Scan:"Ouvrir le scan",lab_DOI:"Page de l’éditeur (DOI)",lab_Webseite:"Ouvrir la page",lab_def:"Ouvrir la page",paywall:"Page de l’éditeur ou payante",scholar:"Chercher sur Google Scholar",publisher:"Page de l’éditeur",toMap:"↑ retour à la carte",backTo:"← retour à ",noAuthor:"Auteur non renseigné",citedBy:(c)=>`Cité par ${c} travaux`,starDoc2:" · thèse de doctorat ou d’habilitation (détectée automatiquement)",starMaster:" · mémoire de master ou de diplôme (qualité à clarifier)",absNote:"Seulement le début du résumé, saisi automatiquement et non évalué.",noAbs:"Aucun résumé enregistré.",absHidden:"Le résumé n’est pas affiché ici, car les droits d’utilisation ne sont pas clarifiés. Il se trouve sur la page de l’éditeur.",noPdf:"Aucun PDF gratuit connu. La page de l’éditeur peut être payante, Google Scholar propose parfois une copie gratuite.",nobody:"Personne trouvé",studiesShort:"études",colM:"Couleur : méthode",colB:"Couleur : contribution aux voies pacifiques",ratingNone:"Contribution aux voies pacifiques : pas encore d’étude évaluée",ratingLine:(lvl,name,prov,n)=>`Contribution aux voies pacifiques : niveau ${lvl} sur 5 (${name})${prov?', provisoire':''}, à partir de ${n} étude${n>1?'s':''} évaluée${n>1?'s':''}`,ratingNames:["peu ou rien", "idée sans preuves pratiques", "indices ou effet partiel", "bonnes preuves, quelques lacunes", "clairement prouvé et efficace"],ratingTitle:"Contribution aux voies pacifiques",ratingHelp:"La couleur montre la contribution d’une personne aux voies pacifiques et non violentes. Elle repose uniquement sur des études lues et évaluées : rouge = peu ou rien, jaune = indices, vert = clairement prouvé et efficace. Gris = pas encore d’étude évaluée. En pointillés = provisoire, seul le résumé a été lu. L’évaluation est une appréciation éditoriale des études et non un jugement sur la personne.",notRated:"non évalué",methodTitle:"Classement de la méthode",methodHelp:"Les zones classent les méthodes de proches de la nature à poison. Le classement est la position de ce site et non une affirmation des études.",cit:"citations",tipThemeX:(n,cnt,res,kn,a,b)=>`<b>${n}</b>${cnt} études · ${res} chercheurs · de ${a} à ${b}<br>${kn}<br><i>Clic : zoomer</i>`,tipRes2:(fl,n,m,cit,a,b,cc,inst,st,rt)=>`<b>${fl} ${n}</b>${m} études · ${cit} citations · de ${a} à ${b}<br>${cc?cc+'<br>':''}${inst?inst+'<br>':''}${st?`★ ${st} thèse${st>1?'s':''}<br>`:''}${rt}<br><i>Clic : voir les études</i>`,statStudies:"Études",statCites:"Citations",statYears:"Période",ratedStudy:"Évaluation de cette étude : niveau "}};
const L=root.getAttribute('data-lang')||'de';const tx=k=>(DICT[L]&&DICT[L][k]!==undefined)?DICT[L][k]:DICT.de[k];const LOC=L;
let DN=null;try{DN=new Intl.DisplayNames([L],{type:'region'});}catch(e){}
const TYPES={en:{'Laborversuch':'Lab experiment','Feldversuch':'Field trial','Beobachtungsstudie':'Observational study','Review oder Überblick':'Review','Umfrage oder Befragung':'Survey','Modell oder Simulation':'Model or simulation'},es:{'Laborversuch':'Ensayo de laboratorio','Feldversuch':'Ensayo de campo','Beobachtungsstudie':'Estudio observacional','Review oder Überblick':'Revisión','Umfrage oder Befragung':'Encuesta','Modell oder Simulation':'Modelo o simulación'},fr:{'Laborversuch':'Essai en laboratoire','Feldversuch':'Essai en plein champ','Beobachtungsstudie':'Étude observationnelle','Review oder Überblick':'Revue de la littérature','Umfrage oder Befragung':'Enquête','Modell oder Simulation':'Modèle ou simulation'}};
const tyx=x=>L==='de'?x:((TYPES[L]||{})[x]||'');
root.innerHTML='<div class="fn-note">'+tx('note')+'</div><div class="bar"><div class="crumb" id="crumb"></div><div class="sw"><input type="text" id="q" placeholder="'+tx('search')+'" autocomplete="off" aria-label="'+tx('searchAria')+'"><div id="sres"></div></div></div><main><div class="stage" id="stage"><svg class="fn-svg" viewBox="0 0 1000 680" role="img" aria-label="'+tx('svgAria')+'"></svg><button type="button" class="fn-back" id="back" style="display:none">'+tx('backLvl')+'</button><div class="ctl" id="ctl"></div><div class="fn-zoom"><button type="button" id="zin" aria-label="'+tx('zin')+'">+</button><button type="button" id="zout" aria-label="'+tx('zout')+'">−</button><button type="button" id="zfit" aria-label="'+tx('zfitAria')+'" title="'+tx('zfitTitle')+'">⤢</button></div><div class="load" id="load">'+tx('loading')+'</div><div class="hint" id="hint"></div></div><div class="side" id="side"></div></main><div id="tip"></div>';
const COL=['#d9694f','#8a9690','#3f9467','#4a7fc4','#4f9cc4','#68ad48','#2f9d99','#b95b78','#e08e2b','#c8922f','#93a83a','#9a7e5f','#d9739a','#9c6fc9','#7d5f4c'];
const CN={AU:'Australien',GB:'Großbritannien',US:'USA',DE:'Deutschland',FR:'Frankreich',CA:'Kanada',NZ:'Neuseeland',IN:'Indien',CN:'China',JP:'Japan',PH:'Philippinen',BE:'Belgien',DK:'Dänemark',NL:'Niederlande',IT:'Italien',ES:'Spanien',CH:'Schweiz',AT:'Österreich',SE:'Schweden',NO:'Norwegen',FI:'Finnland',PL:'Polen',CZ:'Tschechien',HU:'Ungarn',BR:'Brasilien',AR:'Argentinien',ZA:'Südafrika',TZ:'Tansania',KE:'Kenia',EG:'Ägypten',IR:'Iran',TR:'Türkei',IL:'Israel',KR:'Südkorea',TW:'Taiwan',TH:'Thailand',VN:'Vietnam',ID:'Indonesien',MY:'Malaysia',BD:'Bangladesch',PK:'Pakistan',MX:'Mexiko',CL:'Chile',PT:'Portugal',IE:'Irland',RU:'Russland',UA:'Ukraine',RS:'Serbien',SI:'Slowenien',HR:'Kroatien',BG:'Bulgarien',RO:'Rumänien',GR:'Griechenland',MG:'Madagaskar',ET:'Äthiopien',UG:'Uganda',NG:'Nigeria',CO:'Kolumbien',PE:'Peru',SG:'Singapur',HK:'Hongkong',SA:'Saudi-Arabien',LK:'Sri Lanka',NP:'Nepal',MM:'Myanmar',LA:'Laos',KH:'Kambodscha'};
const flag=c=>c&&c.length==2?String.fromCodePoint(...[...c.toUpperCase()].map(x=>127397+x.charCodeAt(0))):'';
const cname=c=>{try{return DN?DN.of(c):(CN[c]||c);}catch(e){return CN[c]||c;}};
const NF=n=>Number(n).toLocaleString(LOC);
const GREY='#b4bdb8';const RC=v=>d3.interpolateRgbBasis(['#cf4b3f','#e0862f','#e2b53c','#8cbf4f','#3f9d5f'])(Math.max(0,Math.min(1,(v-1)/4)));
let cmode='m';
const CLS=()=>(OV&&OV.meta&&OV.meta.klassen)||[];
const kcol=k=>{const c=CLS()[OV.themes[k].kl];return c?c.c:COL[k%COL.length];};
const kname=k=>{const c=CLS()[OV.themes[k].kl];return c?c.n:'';};
const dark=c=>d3.hsl(c).l>.52;
function ratingTxt(r){if(!r||!r.bw)return tx('ratingNone');const lv=Math.round(r.bw);return tx('ratingLine')(lv,tx('ratingNames')[lv-1],r.bv,r.bn);}
function grad(id,col){const defs=svg.select('defs');if(!defs.select('#'+id).empty())return;const gr=defs.append('radialGradient').attr('id',id).attr('cx','35%').attr('cy','30%').attr('r','75%');gr.append('stop').attr('offset','0%').attr('stop-color',d3.color(col).brighter(.7));gr.append('stop').attr('offset','100%').attr('stop-color',d3.color(col).darker(.25));}
const $=s=>root.querySelector(s);
const esc=s=>String(s==null?'':s).replace(/[&<>"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
const SW=root.querySelector('.stage').clientWidth||800;const FS=Math.min(2.8,Math.max(1.15,1050/SW));const RS=Math.max(1,Math.min(2.2,FS*0.8));const W=1000,H=SW<500?1300:(SW<800?860:680);
const FZ=x=>typeof x=='function'?(d=>x(d)*FS):x*FS;
let Hc=H;const setVB=h=>{Hc=h;root.querySelector('svg').setAttribute('viewBox','0 0 1000 '+h);};setVB(H);
let OV=null,NAMES=null,defMin=2;const cache={};
let LOG=document.body.classList.contains('logged-in')&&!!root.getAttribute('data-ajax');
const AJ=root.getAttribute('data-ajax'),GR=root.getAttribute('data-g');
const getJ=async f=>cache[f]||(cache[f]=(async()=>{
  if(LOG){try{const r=await fetch(AJ+'?action=abfn_data&g='+GR+'&f='+encodeURIComponent(f),{credentials:'same-origin'});if(r.ok)return await r.json();}catch(e){}LOG=false;}
  return fetch(base+f+(root.getAttribute('data-v')?'?v='+root.getAttribute('data-v'):'')).then(r=>r.json());})());
const busy=on=>$('#load').style.display=on?'block':'none';
const tagH=k=>`<span class="tag" style="background:${COL[k]}">${esc(OV.themes[k].name)}</span>`;

// ---------- Bühne
const svg=d3.select(root).select('svg');
const view=svg.append('g');
let zoomK=1,sim=null,labelSel=null,stage=null;
let curT=d3.zoomIdentity;
const zoom=d3.zoom().scaleExtent([.4,8]).filter(e=>{if(e.type&&e.type.indexOf('touch')===0)return false;return (!e.ctrlKey||e.type==='wheel')&&!e.button;}).on('zoom',e=>{view.attr('transform',e.transform);zoomK=e.transform.k;curT=e.transform;svg.style('touch-action',zoomK>1.02?'none':'pan-y');updLabels();});
svg.call(zoom).on('dblclick.zoom',null);svg.style('touch-action','pan-y');
(function(){const sn=svg.node();let ts=null;
 const pt=t=>{const r=sn.getBoundingClientRect();return [(t.clientX-r.left)*W/r.width,(t.clientY-r.top)*Hc/r.height];};
 sn.addEventListener('touchstart',e=>{
  if(e.touches.length===2){const a=pt(e.touches[0]),b=pt(e.touches[1]);ts={m:'p',d:Math.hypot(a[0]-b[0],a[1]-b[1])||1,T:curT,c:[(a[0]+b[0])/2,(a[1]+b[1])/2]};e.preventDefault();}
  else if(e.touches.length===1&&curT.k>1.02){ts={m:'m',T:curT,a:pt(e.touches[0])};}
  else ts=null;
 },{passive:false});
 sn.addEventListener('touchmove',e=>{
  if(!ts)return;
  if(ts.m==='p'&&e.touches.length===2){e.preventDefault();const a=pt(e.touches[0]),b=pt(e.touches[1]);const d=Math.hypot(a[0]-b[0],a[1]-b[1])||1,c=[(a[0]+b[0])/2,(a[1]+b[1])/2];const k=Math.max(.4,Math.min(8,ts.T.k*d/ts.d));const p0=[(ts.c[0]-ts.T.x)/ts.T.k,(ts.c[1]-ts.T.y)/ts.T.k];svg.call(zoom.transform,d3.zoomIdentity.translate(c[0]-k*p0[0],c[1]-k*p0[1]).scale(k));}
  else if(ts.m==='m'&&e.touches.length===1){e.preventDefault();const a=pt(e.touches[0]);svg.call(zoom.transform,d3.zoomIdentity.translate(ts.T.x+a[0]-ts.a[0],ts.T.y+a[1]-ts.a[1]).scale(ts.T.k));}
 },{passive:false});
 sn.addEventListener('touchend',e=>{if(e.touches.length===0)ts=null;else if(ts&&ts.m==='p'&&e.touches.length<2)ts=null;});
 sn.addEventListener('touchcancel',()=>{ts=null;});
})();
const TOUCH=window.matchMedia&&window.matchMedia('(hover: none)').matches;
function zbtn(f){if(f===0)svg.transition().duration(300).call(zoom.transform,d3.zoomIdentity);else svg.transition().duration(250).call(zoom.scaleBy,f);}
function updLabels(){
  if(!labelSel)return;
  const k=zoomK,T=curT,fs0=FZ(10.5),items=[];
  labelSel.each(function(d){items.push({el:this,d});});
  items.sort((a,b)=>(b.d.m||0)-(a.d.m||0));
  const placed=[];
  items.forEach(it=>{
    const d=it.d,sx=d.x*k+T.x,sy=d.y*k+T.y,w=(d.n||'').length*fs0*.56,h=fs0*1.25,cx=sx,cy=sy+d.r*k+h*.6;
    const box=[cx-w/2,cy-h/2,cx+w/2,cy+h/2];
    let ok=sx>-20&&sx<W+20&&sy>-20&&sy<H+20&&d.r*k>3;
    if(ok)for(const q of placed){if(box[0]<q[2]&&box[2]>q[0]&&box[1]<q[3]&&box[3]>q[1]){ok=false;break;}}
    if(ok){placed.push(box);it.el.style.display='';it.el.setAttribute('font-size',fs0/k);it.el.setAttribute('y',d.r+fs0/k*1.05);}
    else it.el.style.display='none';
  });
}
function newStage(){
  setVB(H);
  if(sim){sim.stop();sim=null;}
  const old=stage;
  if(old){old.interrupt();old.attr('pointer-events','none').transition().duration(450).style('opacity',0).attr('transform','translate(500 340) scale(2.2) translate(-500 -340)').remove();}
  stage=view.append('g').style('opacity',0).attr('transform','translate(500 340) scale(.45) translate(-500 -340)');
  stage.transition().delay(120).duration(550).style('opacity',1).attr('transform','translate(0 0)');
  svg.call(zoom.transform,d3.zoomIdentity);
  labelSel=null;
  return stage;
}
function glowDefs(){
  const d=svg.append('defs');
  const f=d.append('filter').attr('id','fnglow').attr('x','-30%').attr('y','-30%').attr('width','160%').attr('height','160%');
  f.append('feDropShadow').attr('dx',0).attr('dy',1.5).attr('stdDeviation',2.2).attr('flood-color','#1c3a2c').attr('flood-opacity',.28);
}
glowDefs();
COL.forEach((c,i)=>{const gr=svg.select('defs').append('radialGradient').attr('id','fng'+i).attr('cx','35%').attr('cy','30%').attr('r','75%');gr.append('stop').attr('offset','0%').attr('stop-color',d3.color(c).brighter(.9));gr.append('stop').attr('offset','100%').attr('stop-color',d3.color(c).darker(.3));});
const U=(...s)=>d3.selectAll(s.flatMap(x=>x.nodes()));
function mv(e){const t=$('#tip');let x=e.clientX+14,y=e.clientY+14;if(x+t.offsetWidth>innerWidth-8)x=e.clientX-t.offsetWidth-14;if(y+t.offsetHeight>innerHeight-8)y=e.clientY-t.offsetHeight-14;t.style.left=x+'px';t.style.top=y+'px';}
function attachHover(nodes,links,tipFn){
  if(TOUCH)return;
  const nb=new Map(),add=(a,b)=>{if(!nb.has(a))nb.set(a,new Set());nb.get(a).add(b);};
  links.each(l=>{add(l.source,l.target);add(l.target,l.source);});
  nodes.on('mouseenter.h',(e,d)=>{const ns=nb.get(d)||new Set();
    nodes.classed('dim',n=>n!==d&&!ns.has(n));
    links.classed('dim',l=>l.source!==d&&l.target!==d).classed('hi',l=>l.source===d||l.target===d);
    const t=$('#tip');t.innerHTML=tipFn(d);t.style.display='block';mv(e);})
  .on('mousemove.h',mv)
  .on('mouseleave.h',()=>{nodes.classed('dim',false);links.classed('dim',false).classed('hi',false);$('#tip').style.display='none';});
}

// ---------- Ebene 0: Gesamtnetz
function level0Narrow(){
  state={lv:0};crumb();
  const g=newStage();
  const T=OV.themes,KLS=CLS();
  const classes=[...new Set(T.map(t=>t.kl))].sort((a,b)=>a-b);
  const fsH=FZ(11.5),fsN=FZ(11);let y=12;const blocks=[],nodes=[];
  classes.forEach(c=>{
    const col=(KLS[c]||{}).c||'#999';grad('fnk'+c,col);
    const arr=T.filter(t=>t.kl==c);
    const maxc=Math.max(18,Math.floor(940/(fsH*.56)));let lines=[],ln='';
    ((KLS[c]||{}).n||'').split(' ').forEach(w=>{if((ln+' '+w).length>maxc&&ln){lines.push(ln);ln=w;}else ln=ln?ln+' '+w:w;});lines.push(ln);
    const hdrH=lines.length*fsH*1.2+16;
    const rs=arr.map(t=>Math.min(56,16+Math.sqrt(t.n)*1.8));
    const blockH=hdrH+rs.reduce((s,r)=>s+2*r+14,0)+8;
    blocks.push({y,h:blockH,col,lines});
    let yy=y+hdrH;
    arr.forEach((t,i)=>{const r=rs[i];nodes.push({...t,r,x:28+r,y:yy+r+7,col});yy+=2*r+14;});
    y+=blockH+10;
  });
  setVB(y+4);
  const bg=g.append('g');
  blocks.forEach(b=>{
    bg.append('rect').attr('x',12).attr('y',b.y).attr('width',976).attr('height',b.h).attr('rx',18).attr('fill',b.col).attr('fill-opacity',.11).attr('stroke',b.col).attr('stroke-opacity',.6).attr('stroke-width',1.6);
    const tt=bg.append('text').attr('x',28).attr('y',b.y+fsH+6).attr('font-size',fsH).attr('font-weight',700).attr('fill',d3.color(b.col).darker(1.3));
    b.lines.forEach((l,i)=>tt.append('tspan').attr('x',28).attr('dy',i?fsH*1.2:0).text(l));
  });
  const tn=g.append('g').selectAll('g').data(nodes).join('g').attr('class','node').attr('transform',d=>`translate(${d.x},${d.y})`).on('click',(e,d)=>openTheme(d.k));
  tn.append('circle').attr('r',d=>d.r).attr('fill',d=>`url(#fnk${d.kl})`).attr('stroke','#fff').attr('stroke-width',2).attr('filter','url(#fnglow)');
  tn.each(function(d){
    const maxc=Math.max(14,Math.floor((940-2*d.r-40)/(fsN*.56)));let lines=[],ln='';
    d.name.split(' ').forEach(w=>{if((ln+' '+w).length>maxc&&ln){lines.push(ln);ln=w;}else ln=ln?ln+' '+w:w;});lines.push(ln);
    const t=d3.select(this).append('text').attr('x',d.r+16).attr('font-size',fsN).attr('fill','#23302a');
    const all=lines.concat([NF(d.n)+' '+tx('studies')]);
    all.forEach((l,i)=>t.append('tspan').attr('x',d.r+16).attr('dy',i==0?-(all.length-1)*fsN*.6+fsN*.35:fsN*1.2).attr('font-weight',i==all.length-1?400:700).text(l));
  });
  $('#hint').textContent=tx('hint0');
  $('#ctl').innerHTML='';
  sideIntro();
}
function level0(){
  if(SW<560)return level0Narrow();
  state={lv:0};crumb();
  const g=newStage();
  const T=OV.themes,KLS=CLS();
  const classes=[...new Set(T.map(t=>t.kl))].sort((a,b)=>a-b);
  const nc=classes.length,cols=SW<560?1:(nc>3?2:nc);
  const cnt=c=>T.filter(t=>t.kl==c).length;
  const rowsL=[];let cur=[];
  classes.forEach(c=>{if(cols>1&&cnt(c)>=4){if(cur.length){rowsL.push(cur);cur=[];}rowsL.push([c]);}else{cur.push(c);if(cur.length==cols){rowsL.push(cur);cur=[];}}});
  if(cur.length)rowsL.push(cur);
  const padX=14,padY=12,cells=new Map();
  const wt=row=>Math.max(...row.map(c=>{const arr=T.filter(t=>t.kl==c);return 1.5+Math.sqrt(d3.max(arr,t=>t.n))/26+(arr.length-1)*.3;}));
  const sw=rowsL.reduce((s,r)=>s+wt(r),0);let yy=padY;
  rowsL.forEach(row=>{const hh=(H-padY*2)*wt(row)/sw;const cw=(W-padX*2)/(row.length==1&&cols>1?1:cols);row.forEach((c,ci)=>cells.set(c,{x:padX+ci*cw,y:yy,w:cw-10,h:hh-10}));yy+=hh;});
  const cg=g.append('g');
  classes.forEach(c=>{
    const z=cells.get(c),col=(KLS[c]||{}).c||'#999';grad('fnk'+c,col);
    cg.append('rect').attr('x',z.x).attr('y',z.y).attr('width',z.w).attr('height',z.h).attr('rx',18).attr('fill',col).attr('fill-opacity',.11).attr('stroke',col).attr('stroke-opacity',.6).attr('stroke-width',1.6);
    const fs=FZ(11.5),maxc=Math.max(18,Math.floor((z.w-28)/(fs*.56))),words=((KLS[c]||{}).n||'').split(' ');let lines=[],ln='';
    words.forEach(w=>{if((ln+' '+w).length>maxc&&ln){lines.push(ln);ln=w;}else ln=ln?ln+' '+w:w;});lines.push(ln);
    const tt=cg.append('text').attr('x',z.x+14).attr('y',z.y+fs+6).attr('font-size',fs).attr('font-weight',700).attr('fill',d3.color(col).darker(1.3));
    lines.forEach((l,i)=>tt.append('tspan').attr('x',z.x+14).attr('dy',i?fs*1.15:0).text(l));
    z.top=z.y+10+lines.length*fs*1.15+6;
  });
  const nodes=T.map(t=>{const z=cells.get(t.kl);const rmax=Math.min((z.h-(z.top-z.y))*.46,z.w*.2);return {...t,r:Math.min(rmax,(30+Math.sqrt(t.n)*2.6)*Math.min(RS,1.25)),id:'t'+t.k,cx:z.x+z.w/2,cy:(z.top+z.y+z.h)/2};});
  classes.forEach(c=>{
    const z=cells.get(c),arr=nodes.filter(n=>n.kl==c);
    const s=d3.forceSimulation(arr).force('x',d3.forceX(d=>d.cx).strength(.04)).force('y',d3.forceY(d=>d.cy).strength(.12)).force('col',d3.forceCollide(d=>d.r+10)).stop();
    arr.forEach((n,i)=>{n.x=n.cx+(i-(arr.length-1)/2)*(n.r*2.3);n.y=n.cy+((i%2)?14:-14);});
    for(let i=0;i<300;i++)s.tick();
    arr.forEach(n=>{n.x=Math.max(z.x+n.r+8,Math.min(z.x+z.w-n.r-8,n.x));n.y=Math.max(z.top+n.r,Math.min(z.y+z.h-n.r-8,n.y));});
  });
  const idx=new Map(nodes.map(n=>[n.k,n]));
  const links=[];
  const ll=d3.selectAll([]);
  const tn=g.append('g').selectAll('g').data(nodes).join('g').attr('class','node').attr('transform',d=>`translate(${d.x},${d.y})`).on('click',(e,d)=>openTheme(d.k)).on('mouseenter',(e,d)=>sideTheme(d.k));
  tn.append('circle').attr('r',d=>d.r).attr('fill',d=>`url(#fnk${d.kl})`).attr('stroke','#fff').attr('stroke-width',2).attr('filter','url(#fnglow)');
  tn.each(function(d){
    const col=(KLS[d.kl]||{}).c||'#999',light=dark(col);
    const t=d3.select(this).append('text').attr('text-anchor','middle').attr('fill',light?'#23302a':'#fff').attr('font-weight',600);
    let fs=Math.min(Math.max(9,Math.min(13,d.r/3.2))*FS,d.r/2.2),lines;
    const wrap=()=>{const out=[];let ln='';d.name.split(' ').forEach(w=>{if((ln+' '+w).length*fs*.56>d.r*1.75&&ln){out.push(ln);ln=w}else ln=ln?ln+' '+w:w});out.push(ln);out.push(NF(d.n));return out;};
    lines=wrap();
    for(let i=0;i<4&&lines.length*fs*1.12>d.r*1.7;i++){fs*=.85;lines=wrap();}
    t.attr('font-size',fs);
    lines.forEach((l,i)=>t.append('tspan').attr('x',0).attr('dy',i==0?-(lines.length-1)*fs*.55:fs*1.1).text(l).attr('font-weight',i==lines.length-1?400:600));
  });
  attachHover(tn,ll,d=>tx('tipThemeX')(esc(d.name),NF(d.n),d.res,esc(kname(d.k)),d.y0,d.y1));
  $('#hint').textContent=tx('hint0');
  $('#ctl').innerHTML='';
  sideIntro();
}
// ---------- Ebene 1: Gruppe
async function openTheme(k){
  busy(true);
  const d=await getJ(`forscher-${k}.json`);busy(false);
  state={lv:1,k,country:'',min:defMin};crumb();
  drawTheme();
}
function drawTheme(){
  const {k}=state,d=cache[`forscher-${k}.json`] instanceof Promise?null:null;
  getJ(`forscher-${k}.json`).then(data=>{
    const g=newStage();
    const cs=[...new Set(data.r.flatMap(r=>r.cc.slice(0,1)))].sort((a,b)=>cname(a).localeCompare(cname(b),LOC));
    $('#ctl').innerHTML=(cs.length?`<select id="fc"><option value="">${tx('allCountries')}</option>${cs.map(c=>`<option value="${c}">${flag(c)} ${esc(cname(c))}</option>`).join('')}</select>`:'')+`<select id="fm"><option value="1">${tx('opt1')}</option><option value="2">${tx('opt2')}</option><option value="3">${tx('optN')(3)}</option><option value="5">${tx('optN')(5)}</option><option value="8">${tx('optN')(8)}</option><option value="12">${tx('optN')(12)}</option></select><select id="fcm"><option value="m">${tx('colM')}</option><option value="b">${tx('colB')}</option></select>`;
    if($('#fc')){$('#fc').value=state.country;$('#fc').onchange=e=>{state.country=e.target.value;drawTheme();};}$('#fm').onchange=e=>{state.min=+e.target.value;state.minSet=1;drawTheme();};$('#fcm').value=cmode;$('#fcm').onchange=e=>{cmode=e.target.value;drawTheme();};
    let all=data.r.map((r,i)=>({...r,i,r:(5+Math.sqrt(r.s.length)*3.4)*RS,m:r.s.length}));
    if(SW<800&&!state.minSet){const fit=m=>all.filter(r=>r.m>=m&&(!state.country||r.cc[0]==state.country)).length;for(const m of [state.min,2,3,5,8,12]){if(m<state.min)continue;state.min=m;if(fit(m)<=110)break;}}
    $('#fm').value=state.min;
    let nodes=all.filter(r=>r.m>=state.min&&(!state.country||r.cc[0]==state.country)).slice(0,SW<800?130:450);
    const ids=new Set(nodes.map(n=>n.i));
    const links=data.e.filter(([a,b])=>ids.has(a)&&ids.has(b)).map(([a,b,v])=>({source:a,target:b,v}));
    const idm=new Map(nodes.map(n=>[n.i,n]));
    links.forEach(l=>{l.source=idm.get(l.source);l.target=idm.get(l.target);});
    const col=kcol(k);grad('fnk'+OV.themes[k].kl,col);
    const linked=new Set();links.forEach(l=>{linked.add(l.source.i);linked.add(l.target.i);});
    sim=d3.forceSimulation(nodes).force('link',d3.forceLink(links).distance(38).strength(.6)).force('charge',d3.forceManyBody().strength(-60)).force('c',d3.forceCenter(W/2,H/2)).force('col',d3.forceCollide(d=>d.r+3)).force('x',d3.forceX(W/2).strength(.045)).force('y',d3.forceY(H/2).strength(.07));
    const l=g.append('g').attr('stroke','#7fb99b').selectAll('line').data(links).join('line').attr('stroke-opacity',.5).attr('stroke-width',d=>.7+Math.min(4,d.v*.6));
    const n=g.append('g').selectAll('g').data(nodes).join('g').attr('class','node').on('click',(e,d)=>openResearcher(d.id,k)).call(d3.drag().on('start',(e,d)=>{if(!e.active)sim.alphaTarget(.25).restart();d.fx=d.x;d.fy=d.y;}).on('drag',(e,d)=>{d.fx=e.x;d.fy=e.y;}).on('end',(e,d)=>{if(!e.active)sim.alphaTarget(0);d.fx=null;d.fy=null;}));
    n.append('circle').attr('r',d=>d.r).attr('fill',d=>cmode=='b'?(d.bw?RC(d.bw):GREY):`url(#fnk${OV.themes[k].kl})`).attr('fill-opacity',d=>linked.has(d.i)?1:.7).attr('stroke',d=>cmode=='b'&&d.bw&&d.bv?'#23302a':'#fff').attr('stroke-dasharray',d=>cmode=='b'&&d.bw&&d.bv?'3 2':null).attr('stroke-width',d=>cmode=='b'&&d.bw?2:1.2);
    n.filter(d=>d.st>0).append('text').attr('text-anchor','middle').attr('dy','-.9em').attr('y',d=>-d.r+2).attr('font-size',FZ(11)).attr('fill','#e0a100').text('★');
    n.append('text').attr('class','fl').attr('text-anchor','middle').attr('dy','.35em').attr('font-size',FZ(d=>Math.max(8,d.r*.8))).attr('fill','#fff').text(d=>d.r>9?d.cc[0]||'':'');
    labelSel=n.append('text').datum(function(){return d3.select(this.parentNode).datum();}).attr('text-anchor','middle').attr('y',d=>d.r+11).attr('font-size',FZ(10.5)).attr('fill','#2c4a3b').text(d=>d.n);
    
    attachHover(n,l,d=>tx('tipRes2')(flag(d.cc[0]),esc(d.n),d.m,NF(d.cit),d.y0,d.y1,esc(d.cc.map(cname).join(', ')),esc(d.in[0]||''),d.st,ratingTxt(d)));
    let tk=0;sim.on('tick',()=>{l.attr('x1',d=>d.source.x).attr('y1',d=>d.source.y).attr('x2',d=>d.target.x).attr('y2',d=>d.target.y);n.attr('transform',d=>`translate(${d.x},${d.y})`);if(++tk%25===0)updLabels();}).on('end',updLabels);
    updLabels();
    $('#hint').textContent=tx('hint1')(nodes.length,state.min,SW<800&&state.min>2);
    sideTheme(k,true,data,nodes.length);
  });
}
// ---------- Ebene 2: Person
const R={};
async function findResearcher(id,k){
  const data=await getJ(`forscher-${k}.json`);
  return data.r.find(r=>r.id==id);
}
async function openResearcher(id,k){
  busy(true);
  if(!NAMES)NAMES=Object.fromEntries((await getJ('namen.json')).map(a=>[a[0],a]));
  const f=await findResearcher(id,k);
  if(!f){busy(false);return;}
  const sets=await Promise.all(f.sk.map(x=>getJ(`studien-${x}.json`)));
  busy(false);
  const want=new Set(f.s);
  const st=sets.flat().filter(s=>want.has(s.i)).sort((a,b)=>a.y-b.y);
  state={lv:2,k,id,f,st};crumb();
  drawPerson(f,st,k);
}
function drawPerson(f,st,k){
  const g=newStage();$('#ctl').innerHTML='';
  const cx=W/2,cy=H/2;
  // Mitforschende
  const co=new Map();
  st.forEach(s=>(s.u||[]).forEach(u=>{if(u!=f.id)co.set(u,(co.get(u)||0)+1);}));
  const cos=[...co].map(([id,v])=>({id,v,nm:NAMES[id]})).filter(c=>c.nm).sort((a,b)=>b.v-a.v).slice(0,10);
  cos.forEach((c,i)=>{const a=i/cos.length*Math.PI*2-Math.PI/2;c.x=cx+Math.cos(a)*125;c.y=cy+Math.sin(a)*125;c.r=(7+Math.sqrt(c.v)*3)*RS;c.k=c.nm[2];});
  const n=st.length,rOut=n>30?270:235;
  const studs=st.map((s,i)=>{const a=i/n*Math.PI*2-Math.PI/2;const rr=rOut+(n>16?(i%2?14:-14):0);return{...s,gx:cx+Math.cos(a)*rr,gy:cy+Math.sin(a)*rr,r:Math.min(15,4.5+Math.sqrt(s.c)*.55)*RS,a};});
  const col=kcol(k);grad('fnk'+OV.themes[k].kl,col);
  const L=g.append('g');
  const byId=new Map(cos.map(c=>[c.id,c]));
  const ctr={gx:cx,gy:cy,center:1};cos.forEach(c=>{c.gx=c.x;c.gy=c.y;});
  const lk=[];
  studs.forEach(s=>{lk.push({source:ctr,target:s,t:0});(s.u||[]).forEach(u=>{const c=byId.get(u);if(c)lk.push({source:c,target:s,t:1});});});
  cos.forEach(c=>lk.push({source:ctr,target:c,t:2,v:c.v}));
  const ls=L.selectAll('line').data(lk).join('line').attr('x1',d=>d.source.gx).attr('y1',d=>d.source.gy).attr('x2',d=>d.target.gx).attr('y2',d=>d.target.gy).attr('stroke',d=>d.t==0?col:'#7fb99b').attr('stroke-opacity',d=>d.t==0?.22:d.t==1?.4:.5).attr('stroke-width',d=>d.t==2?.8+d.v*.5:1);
  // Studien
  const sn=g.append('g').selectAll('g').data(studs).join('g').attr('class','node').attr('transform',d=>`translate(${d.gx},${d.gy})`).on('click',(e,d)=>sideStudy(d));
  sn.append('circle').attr('r',d=>d.r).attr('fill',d=>d.o?'#c9ecc3':'#ffffff').attr('stroke',d=>d.bw?RC(d.bw):(d.st?'#e0a100':(d.o?'#3f9d5f':'#8fa89a'))).attr('stroke-dasharray',d=>d.bw&&d.bv?'4 2.5':null).attr('stroke-width',d=>d.bw?3.4:(d.st?2.8:1.4)).attr('filter',d=>d.st?'url(#fnglow)':null);
  sn.filter(d=>d.st).append('text').attr('text-anchor','middle').attr('dy','.36em').attr('font-size',FZ(d=>d.r+3)).attr('fill','#e0a100').text(d=>d.st);
  sn.append('text').attr('text-anchor','middle').attr('y',d=>d.r+10).attr('font-size',FZ(9)).attr('fill','#6b8577').text(d=>d.y);
  // Mitforschende
  const cn=g.append('g').selectAll('g').data(cos).join('g').attr('class','node').attr('transform',d=>`translate(${d.x},${d.y})`).on('click',(e,d)=>openResearcher(d.id,d.k));
  cn.append('circle').attr('r',d=>d.r).attr('fill',d=>kcol(d.k)).attr('stroke','#fff').attr('stroke-width',1.2);
  cn.append('text').attr('text-anchor','middle').attr('y',d=>d.r+11).attr('font-size',FZ(10)).attr('fill','#2c4a3b').text(d=>d.nm[1]);
  // Person
  const pc=g.append('g').attr('transform',`translate(${cx},${cy})`);
  pc.append('circle').attr('r',46*Math.min(RS,1.4)).attr('fill',col).attr('opacity',.2);
  pc.datum(ctr).attr('class','node');pc.append('circle').attr('r',36*Math.min(RS,1.4)).attr('fill',`url(#fnk${OV.themes[k].kl})`).attr('stroke','#fff').attr('stroke-width',2.5).attr('filter','url(#fnglow)');
  pc.append('text').attr('text-anchor','middle').attr('dy','.35em').attr('font-size',FZ(15)).attr('font-weight',700).attr('fill','#fff').text(f.cc[0]||'');
  pc.append('text').attr('text-anchor','middle').attr('y',58).attr('font-size',FZ(13)).attr('font-weight',600).attr('fill','#fff').text(f.n);
  attachHover(U(sn,cn,pc),ls,d=>d.center?tx('tipCenter')(esc(f.n),f.s.length,f.y0,f.y1):d.nm?tx('tipCo')(esc(d.nm[1]),d.v,d.nm[3]):tx('tipStudy')(d.st?d.st+' ':'',esc(d.t),d.y,d.j?' · '+esc(d.j):'',d.c,d.o)+(d.bw?'<br><i>'+tx('ratedStudy')+d.bw+(d.bv?' *':'')+'</i>':''));
  $('#hint').textContent=tx('hint2');
  sideResearcher(f,st,k);
}
// ---------- Seitenleiste
function ratingLegend(){const names=tx('ratingNames');return `<h3>${tx('ratingTitle')}</h3><div class="meta" style="line-height:1.9">${[1,2,3,4,5].map(i=>`<span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:${RC(i)};margin:0 5px 0 0;vertical-align:-1px"></span>${i} ${esc(names[i-1])}<br>`).join('')}<span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:${GREY};margin:0 5px 0 0;vertical-align:-1px"></span>${tx('notRated')}</div><div class="small" style="margin-top:6px">${tx('ratingHelp')}</div>`;}
function sideIntro(){
  const T=OV.themes;
  $('#side').innerHTML=`<h3 style="margin-top:0">${tx('introTitle')}</h3>
  <p style="font-size:13.5px">${tx('introBody')}</p>
  <div class="stats"><div class="stat"><b>${NF(d3.sum(T,x=>x.n))}</b><span>${tx('studies')}</span></div><div class="stat"><b>${NF(d3.sum(T,x=>x.res))}</b><span>${tx('researchers')}</span></div><div class="stat"><b>${d3.sum(T,x=>x.star)}</b><span>${tx('starDoc')}</span></div></div>
  <h3>${tx('methodTitle')}</h3>${CLS().filter(c=>!c.h).map(c=>`<div class="meta" style="margin:3px 0"><span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:${c.c};margin-right:6px;vertical-align:-1px"></span>${esc(c.n)}</div>`).join('')}<div class="small" style="margin-top:6px">${tx('methodHelp')}</div>${OV.meta.gesperrt?`<div class="small" style="margin-top:6px;font-weight:600">🔒 ${tx('lockedNote')}</div>`:''}
  <h3>${tx('groups')}</h3>`+T.map(x=>`<div class="item" onclick="FN_.openTheme(${x.k})"><span class="tag" style="background:${COL[x.k]}">${esc(x.name)}</span><div class="meta">${NF(x.n)} ${tx('studies')} · ${x.res} ${tx('researchers')}</div></div>`).join('')+
  `<div class="leg">${tx('legend')}</div>${ratingLegend()}`;
}
function sideTheme(k,pin,data,shown){
  if(pin===undefined&&state.lv==1)return;
  const t=OV.themes[k];
  $('#side').innerHTML=`${tagH(k)}<h3 style="margin-top:6px">${esc(t.name)}</h3>
  <div class="stats"><div class="stat"><b>${NF(t.n)}</b><span>${tx('studies')}</span></div><div class="stat"><b>${t.res}</b><span>${tx('researchers')}</span></div><div class="stat"><b>${t.open}</b><span>${tx('openRead')}</span></div><div class="stat"><b>${t.star}</b><span>${tx('starQual')}</span></div></div>
  <div class="meta">${tx('years')(t.y0,t.y1)}${t.ccs.length?tx('topCountries')+t.ccs.map(c=>flag(c)+' '+esc(cname(c))).join(', '):''}</div>
  <div class="meta" style="margin:6px 0"><span style="display:inline-block;width:12px;height:12px;border-radius:50%;background:${kcol(k)};margin-right:6px;vertical-align:-1px"></span>${esc(kname(k))}</div>${state.lv==1?ratingLegend():''}<h3>${tx('topAuthors')}</h3>`+t.top.map(p=>`<div class="item" onclick="FN_.openResearcher('${p.id}',${k})"><div class="t">${esc(p.n)}</div><div class="meta">${p.cc[0]?flag(p.cc[0])+' '+esc(cname(p.cc[0]))+' · ':''}${p.m} ${tx('studies')}</div></div>`).join('')+
  (state.lv==0?`<p class="small" style="margin-top:10px"><span class="link" onclick="FN_.openTheme(${k})">${tx('openGroup')}</span></p>`:'');
}
function sideResearcher(f,st,k){
  const open=st.filter(s=>s.o).length;
  const th=f.th.map(([t,v])=>`<div style="margin:3px 0"><span class="small">${esc(t)} (${v})</span><div class="bb" style="width:${Math.round(100*v/f.s.length)}%;background:${COL[OV.themes.findIndex(x=>x.name==t)]||'#777'}"></div></div>`).join('');
  $('#side').innerHTML=`<div style="font-size:22px">${f.cc.slice(0,3).map(flag).join(' ')}</div><h3 style="margin:2px 0">${esc(f.n)}${f.st?' <span style="color:#c99a00">★</span>':''}</h3>
  <div class="meta">${(f.in.length||f.cc.length)?esc(f.in.join('; '))+(f.in.length&&f.cc.length?' · ':'')+f.cc.map(c=>esc(cname(c))).join(', '):tx('noInst')}</div>
  <div class="stats"><div class="stat"><b>${f.s.length}</b><span>${tx('statStudies')}</span></div><div class="stat"><b>${NF(f.cit)}</b><span>${tx('statCites')}</span></div><div class="stat"><b>${f.y0}–${f.y1}</b><span>${tx('statYears')}</span></div></div>
  <div class="meta" style="margin:4px 0 8px"><span style="display:inline-block;width:13px;height:13px;border-radius:50%;background:${f.bw?RC(f.bw):GREY};margin-right:6px;vertical-align:-2px;${f.bw&&f.bv?'border:2px dashed #23302a;box-sizing:border-box':''}"></span>${esc(ratingTxt(f))}</div>
  <p style="font-size:13.5px">${tx('bio')(esc(f.n),f.s.length,f.y0,f.y1,NF(f.cit),open,f.st)}</p>
  <h3>${tx('themesH')}</h3>${th}<h3>${tx('studiesH')}</h3><div id="sl"></div>`;
  const arr=[...st].sort((a,b)=>b.c-a.c);let shown=0;
  const box=$('#sl');const more=document.createElement('button');more.className='more';
  const draw=()=>{box.insertAdjacentHTML('beforeend',arr.slice(shown,shown+10).map(s=>`<div class="item" data-i="${s.i}"><div class="t">${s.st?s.st+' ':''}${esc(s.t)}</div><div class="meta">${s.y} · ${s.c} ${tx('cites')}${s.o?' · <b style="color:#2e5e3e">'+tx('openRead')+'</b>':''}</div></div>`).join(''));shown+=10;more.style.display=shown>=arr.length?'none':'';more.textContent=tx('more')(arr.length-shown);};
  box.onclick=e=>{const it=e.target.closest('.item');if(it){const s=st.find(x=>x.i==it.dataset.i);if(s)sideStudy(s);}};
  more.onclick=draw;box.after(more);draw();
}
function toMap(){$('#stage').scrollIntoView({behavior:'smooth',block:'start'});}
function sideStudy(s){setTimeout(focusSide,30);
  const lab=tx('lab_'+s.lt)||tx('lab_def');
  const q=encodeURIComponent(s.t);
  let b='';
  if(s.o&&s.l)b+=`<a class="btn" href="${esc(s.l)}" target="_blank" rel="noopener noreferrer">${lab}</a>`;
  else{const v=s.v||s.l;if(v)b+=`<a class="btn alt" href="${esc(v)}" target="_blank" rel="noopener noreferrer">${tx('paywall')}</a>`;
    b+=`<a class="btn alt" href="https://scholar.google.com/scholar?q=${q}" target="_blank" rel="noopener noreferrer">${tx('scholar')}</a>`;}
  if(s.o&&s.v)b+=`<a class="btn alt" href="${esc(s.v)}" target="_blank" rel="noopener noreferrer">${tx('publisher')}</a>`;
  const up=SW<800?`<div class="small" style="margin-bottom:6px"><span class="link" onclick="FN_.toMap()">${tx('toMap')}</span></div>`:'';
  const back=up+(state.lv==2?`<div class="small" style="margin-bottom:6px"><span class="link" onclick="FN_.sideResearcher(FN_.state.f,FN_.state.st,FN_.state.k)">${tx('backTo')}${esc(state.f.n)}</span></div>`:'');
  $('#side').innerHTML=`${back}<div>${s.st?`<span style="color:#c99a00;font-size:18px">${s.st}</span> `:''}<span class="meta">${s.y}${s.j?' · '+esc(s.j):''}</span></div>
  <h3 style="margin-top:4px">${esc(s.t)}</h3><div class="meta">${esc(s.a)||tx('noAuthor')}</div>
  <div class="meta" style="margin:6px 0">${s.bw?'<b>'+tx('ratedStudy')+s.bw+(s.bv?' *':'')+'</b> · ':''}${tx('citedBy')(s.c)}${(s.ty&&tyx(s.ty))?' · '+esc(tyx(s.ty)):''}${s.st=='★'?tx('starDoc2'):s.st=='☆'?tx('starMaster'):''}</div>
  ${s.ab?`<p style="font-size:13.5px">${esc(s.ab)} …</p><div class="small">${tx('absNote')}</div>`:`<div class="small">${s.o?tx('noAbs'):tx('absHidden')}</div>`}
  <div style="margin-top:8px">${b}</div>${s.o?'':'<div class="small" style="margin-top:6px">'+tx('noPdf')+'</div>'}`;
}
// ---------- Krümel + Suche
let state={lv:0};
function goBack(){if(state.lv==2)openTheme(state.k);else if(state.lv==1)level0();}
function focusSide(){if(SW<800)$('#side').scrollIntoView({behavior:'smooth',block:'start'});}
function crumb(){
  $('#back').style.display=state.lv>0?'block':'none';
  $('#back').textContent=state.lv==2?tx('backGroup'):tx('backNet');
  let h=`<a onclick="FN_.level0()">${tx('net')}</a>`;
  if(state.lv>=1)h+=` › ${state.lv==1?'<b>':'<a onclick="FN_.openTheme('+state.k+')">'}${esc(OV.themes[state.k].name)}${state.lv==1?'</b>':'</a>'}`;
  if(state.lv==2)h+=` › <b>${esc(state.f.n)}</b>`;
  $('#crumb').innerHTML=h;
}
const qi=$('#q'),sr=$('#sres');
qi.addEventListener('input',async()=>{
  const q=qi.value.trim().toLowerCase();
  if(q.length<2){sr.style.display='none';return;}
  const arr=await getJ('namen.json');
  const hits=arr.filter(a=>a[1].toLowerCase().includes(q)).sort((a,b)=>b[3]-a[3]).slice(0,10);
  sr.innerHTML=hits.length?hits.map(a=>`<div data-id="${a[0]}" data-k="${a[2]}"><b>${esc(a[1])}</b> <span class="meta">${a[3]} ${tx('studies')} · ${esc(OV.themes[a[2]].name)}</span></div>`).join(''):'<div class="meta">'+tx('nobody')+'</div>';
  sr.style.display='block';
});
sr.addEventListener('click',e=>{const d=e.target.closest('[data-id]');if(d){sr.style.display='none';qi.value='';openResearcher(d.dataset.id,+d.dataset.k);}});
root.addEventListener('click',e=>{if(!e.target.closest('.sw'))sr.style.display='none';});
$('#back').onclick=goBack;$('#zfit').onclick=()=>zbtn(0);$('#zin').onclick=()=>zbtn(1.5);$('#zout').onclick=()=>zbtn(1/1.5);root.addEventListener('keydown',e=>{if(e.key=='Escape'&&state.lv>0)goBack();});
window.FN_={toMap,openTheme,openResearcher,level0,sideResearcher,get state(){return state;}};
getJ('uebersicht.json').then(o=>{OV=o;if(OV.meta&&OV.meta.min)defMin=OV.meta.min;level0();}).catch(e=>{$('#side').textContent='Daten konnten nicht geladen werden: '+e;});

};
})();
