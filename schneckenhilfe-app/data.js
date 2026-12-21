/* Schneckenhilfe App – Inhalte (offline gebündelt). Keine tötenden Mittel, nie Kieselgur/Eierschalen. */
window.DATA = {
  symptoms: [
    { id: "fraß", icon: "🥬", label: "Löcher in Blättern", sub: "Unregelmäßig angefressen, oft mit Schleim" },
    { id: "weg", icon: "🌱", label: "Junge Pflanzen verschwunden", sub: "Keimlinge/Setzlinge über Nacht abgefressen" },
    { id: "schleim", icon: "✨", label: "Nur Schleimspuren", sub: "Silbrige Spuren, Schaden noch klein" },
    { id: "viele", icon: "🐌", label: "Ich sehe viele Schnecken", sub: "Abends/nach Regen sehr viele im Beet" },
    { id: "eier", icon: "🥚", label: "Kleine weiße Perlen im Boden", sub: "Gelege unter Steinen, Brettern, Laub" },
    { id: "keine", icon: "❓", label: "Fraß, aber kein Schleim", sub: "Vielleicht gar keine Schnecke" }
  ],
  places: [
    { id: "gemuese", icon: "🥕", label: "Gemüsebeet" },
    { id: "zier", icon: "🌷", label: "Blumenbeet" },
    { id: "kuebel", icon: "🪴", label: "Kübel / Topf" },
    { id: "haus", icon: "🏡", label: "Gewächshaus / Hochbeet" }
  ],
  amounts: [
    { id: "wenig", icon: "🙂", label: "Wenig", sub: "Einzelne Schäden" },
    { id: "viel", icon: "😟", label: "Viel", sub: "Schäden jede Nacht" }
  ],
  /* Ergebnisse je Symptom: diagnose + Schritte (sofort / woche / vorbeugen) je Menge */
  results: {
    "fraß": {
      title: "Schnecken fressen Deine Blätter",
      diag: "Unregelmäßige Löcher mit Schleimspuren sind ein typisches Schneckenzeichen. Meist sind es Nacktschnecken, die nachts und bei Feuchtigkeit fressen.",
      wenig: { now: ["Geh abends oder früh morgens mit Taschenlampe los und sammle die Schnecken ab.", "Trage sie weit weg, zum Beispiel an einen Waldrand."], week: ["Lege feuchte Bretter als Verstecke aus. Morgens darunter absammeln.", "Gieße nur morgens, nie abends."], prev: ["Schützende Kanten (Schneckenzaun) um das Beet.", "Mulch nicht direkt an die Jungpflanzen legen."] },
      viel: { now: ["Sammle jeden Abend und jeden Morgen ab, eine Woche lang.", "Schütze die wichtigsten Pflanzen sofort mit einem Schneckenzaun oder Kupferband."], week: ["Brett-Verstecke an mehreren Stellen. Täglich leeren.", "Beet aufräumen: Laub, Bretter und Steine weg, die nicht Fallen sind."], prev: ["Igel, Kröten, Laufenten und Vögel fördern (Laubhaufen, Wasserstelle).", "Anfällige Pflanzen (Salat) im Hochbeet oder Kübel ziehen."] }
    },
    "weg": {
      title: "Jungpflanzen sind besonders gefährdet",
      diag: "Keimlinge und Setzlinge sind weich und werden zuerst gefressen. Oft reicht eine Nacht.",
      wenig: { now: ["Schütze Jungpflanzen sofort einzeln (Flaschenring, Schneckenkragen).", "Sammle abends ab."], week: ["Setze Pflanzen erst aus, wenn sie kräftiger sind. Vorziehen im Haus."], prev: ["Keimlinge auf dem Fensterbrett vorziehen.", "Beet vorher von Verstecken freimachen."] },
      viel: { now: ["Decke das Beet über Nacht mit Vlies oder Gitter ab.", "Setze neu, sobald der Schutz steht."], week: ["Aussaat im Kübel oder Hochbeet mit Kupferband am Rand.", "Abends und morgens absammeln."], prev: ["Starke, größere Setzlinge verwenden.", "Schneckenzaun fest einbauen."] }
    },
    "schleim": {
      title: "Noch früh dran, das ist gut",
      diag: "Schleimspuren zeigen, dass Schnecken unterwegs sind, aber der Schaden ist noch klein. Jetzt ist der beste Zeitpunkt zum Handeln.",
      wenig: { now: ["Folge den Spuren: Sie führen zum Versteck. Dort absammeln."], week: ["Brett-Verstecke auslegen und beobachten."], prev: ["Beet trocken und aufgeräumt halten."] },
      viel: { now: ["Absammeln am Abend. Finde die Hauptverstecke."], week: ["Zaun oder Kupferband an gefährdeten Beeten."], prev: ["Natürliche Feinde fördern."] }
    },
    "viele": {
      title: "Viele Schnecken: Jetzt Dein Beet ordnen",
      diag: "Wenn abends viele Schnecken zu sehen sind, ist der Garten feucht und voller Verstecke. Das lässt sich verändern.",
      wenig: { now: ["Abends 15 Minuten absammeln."], week: ["Verstecke reduzieren (Bretter, Laub, Steine) und gezielt Sammelstellen anlegen."], prev: ["Morgens gießen, Beet luftig halten."] },
      viel: { now: ["Absammeln morgens und abends, Eimer mit Deckel bereithalten.", "Wertvolle Pflanzen mit Zaun schützen."], week: ["Täglich Brett-Fallen leeren.", "Feuchte Ecken trocken legen."], prev: ["Feinde fördern: Igelhaus, Kröten-Versteck, Wasserstelle.", "Hochbeete für empfindliche Pflanzen."] }
    },
    "eier": {
      title: "Du hast Schneckeneier gefunden",
      diag: "Weißlich-durchsichtige Perlen (2–4 mm) in Häufchen unter Steinen, Brettern oder Laub sind meist Schneckeneier. Gut, dass Du sie gefunden hast.",
      wenig: { now: ["Sammle die Gelege ein und entsorge sie über den Hausmüll (nicht auf den Kompost).", "Suche in der Nähe nach weiteren Gelegen."], week: ["Kontrolliere feuchte, schattige Ecken."], prev: ["Im Herbst Boden an Versteckplätzen lockern, damit Gelege austrocknen oder von Vögeln gefunden werden."] },
      viel: { now: ["Alle Gelege einsammeln, Orte merken.", "Schutz für Jungpflanzen vorbereiten."], week: ["Alle zwei Tage kontrollieren."], prev: ["Verstecke im Garten dauerhaft reduzieren.", "Vögel und Igel fördern."] }
    },
    "keine": {
      title: "Vielleicht ist es keine Schnecke",
      diag: "Fraß ohne Schleimspur kann von Raupen, Käfern, Dickmaulrüsslern, Vögeln oder Mäusen stammen. Schau abends mit Taschenlampe nach: Ohne Schnecken lohnt sich Schneckenschutz nicht.",
      wenig: { now: ["Kontrolliere abends und morgens mit Taschenlampe.", "Fotografiere den Schaden und die Tiere, die Du siehst."], week: ["Prüfe die Blattunterseiten auf Raupen und Käfer."], prev: ["Beobachte, bevor Du etwas unternimmst."] },
      viel: { now: ["Kontrolliere gezielt nachts und frage in einer Garten-Gruppe nach, mit Foto."], week: ["Teste einen Schutz an einer Pflanze, um die Ursache einzugrenzen."], prev: ["Beobachte weiter."] }
    }
  },
  placeTips: {
    gemuese: "Gemüsebeet: Salat und Kohl am meisten schützen, Zaun um das ganze Beet lohnt sich.",
    zier: "Blumenbeet: Hosta, Dahlien und Tagetes zuerst schützen. Kupferband um Einzelpflanzen im Topf.",
    kuebel: "Kübel: Kupferband um den Rand, Topf auf Füße stellen, nicht direkt unter Hecken platzieren.",
    haus: "Hochbeet/Gewächshaus: Schnecken kommen von unten. Rand abdichten, vorher alle Tiere absammeln."
  },
  /* Tipps: saison 1-12 (Liste Monate) oder "alle" */
  tips: [
    { id: "t1", title: "Abends Taschenlampe", text: "Nach dem Regen geh mit Taschenlampe los. Dann sind die meisten Schnecken unterwegs und leicht abzusammeln.", months: "alle" },
    { id: "t2", title: "Morgens gießen", text: "Gieße morgens statt abends. Bis zur Nacht trocknet die Oberfläche ab, und das mögen Schnecken weniger.", months: "alle" },
    { id: "t3", title: "Brett als Falle", text: "Lege ein Brett auf den Boden. Schnecken verstecken sich tagsüber darunter. Morgens einsammeln.", months: [3,4,5,6,7,8,9,10] },
    { id: "t4", title: "Kupferband für Kübel", text: "Ein Kupferband am Topfrand hält viele Schnecken fern. Das Band muss sauber und ohne Lücke sein.", months: [4,5,6,7,8,9] },
    { id: "t5", title: "Gelege suchen", text: "Im Frühjahr und Herbst unter Steinen und Laub nach Eiern schauen. Jedes entfernte Gelege spart viele Schnecken.", months: [3,4,9,10] },
    { id: "t6", title: "Salat im Hochbeet", text: "Salat ist Schneckenfutter Nummer 1. Im Hochbeet mit Rand-Schutz ist er viel sicherer.", months: [4,5,6,7,8,9] },
    { id: "t7", title: "Igel willkommen", text: "Ein Laubhaufen in einer ruhigen Ecke gibt Igeln ein Zuhause. Igel fressen Schnecken.", months: [9,10,11] },
    { id: "t8", title: "Schneckenzaun richtig", text: "Der Zaun braucht eine nach außen gebogene Kante. Innen dürfen keine Schnecken bleiben und keine Blätter die Kante überbrücken.", months: [3,4,5,6,7,8,9] },
    { id: "t9", title: "Wasserstelle", text: "Eine flache Wasserschale hilft Kröten, Vögeln und Igeln. Sie sind natürliche Schnecken-Feinde.", months: [5,6,7,8] },
    { id: "t10", title: "Jungpflanzen vorziehen", text: "Setze nur kräftige Pflanzen ins Beet. Kleine Setzlinge sind ein Leckerbissen.", months: [3,4,5] },
    { id: "t11", title: "Mulch mit Abstand", text: "Mulch speichert Feuchtigkeit. Lass einen handbreiten Abstand zu empfindlichen Pflanzen.", months: [4,5,6,7,8] },
    { id: "t12", title: "Nach dem Regen", text: "Zwei Stunden nach starkem Regen sind die Schnecken unterwegs. Das ist die beste Sammelzeit.", months: [4,5,6,7,8,9,10] },
    { id: "t13", title: "Winter: Boden lockern", text: "Im Winter den Boden an Verstecken auflockern. Frost schadet den Gelegen, und Vögel finden sie.", months: [11,12,1,2] },
    { id: "t14", title: "Schneckenarme Pflanzen", text: "Lavendel, Salbei, Thymian und Rosmarin werden von Schnecken meist gemieden.", months: "alle" },
    { id: "t15", title: "Keine Schneckenkorn-Hast", text: "Gift trifft auch Igel und Haustiere. Probiere zuerst Absammeln, Zaun und Kupfer.", months: "alle" },
    { id: "t16", title: "Winterquartier planen", text: "Im Winter Beete aufräumen: Wo keine Verstecke sind, überwintern weniger Schnecken.", months: [11,12,1,2] }
  ],
  info: {
    title: "Über diese App",
    text: "Die Schneckenhilfe-App gibt Dir einfache Schritte gegen Schnecken im Garten. Sie funktioniert ohne Internet. Deine Merkliste bleibt nur auf Deinem Gerät.",
    privacy: "Datenschutz: Die App sammelt keine Daten, braucht kein Konto und setzt keine Tracker ein. Die Merkliste liegt nur auf Deinem Gerät und lässt sich unten löschen."
  }
};
