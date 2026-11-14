package com.aquellaslunas.astronomy

/** Small factual subset from the user's web project; see docs/catalogos-celestes.md.
 * Does not imply a licence for the full Hipparcos/SIMBAD databases. */
object CelestialCatalog {
    const val VERSION = "hipparcos-i-239-2026-07-25"
    const val SOURCE = "ESA 1997 Hipparcos I/239; web TonightCatalog"
    fun objects(): List<CatalogObject> = listOf(
        CatalogObject("sirius","Sirio",ObjectKind.STAR,101.28854105,-16.71314306,1991.25,-546.01,-1223.08,379.21,-1.44,"HIP 32349",SOURCE,declaredConstellationAbbreviation="CMa",declaredConstellationName="Can Mayor"),
        CatalogObject("canopus","Canopo",ObjectKind.STAR,95.98787763,-52.69571799,1991.25,19.99,23.67,10.43,-0.62,"HIP 30438",SOURCE,declaredConstellationAbbreviation="Car",declaredConstellationName="Quilla"),
        CatalogObject("alpha_centauri","Alfa Centauri",ObjectKind.STAR,219.92041034,-60.83514707,1991.25,-3678.19,481.84,742.12,-0.01,"HIP 71683",SOURCE,declaredConstellationAbbreviation="Cen",declaredConstellationName="Centauro"),
        CatalogObject("arcturus","Arcturus",ObjectKind.STAR,213.91811403,19.18726997,1991.25,-1093.45,-1999.40,88.85,-0.05,"HIP 69673",SOURCE,declaredConstellationAbbreviation="Boo",declaredConstellationName="Boyero"),
        CatalogObject("vega","Vega",ObjectKind.STAR,279.23410832,38.78299311,1991.25,201.02,287.46,128.93,0.03,"HIP 91262",SOURCE,declaredConstellationAbbreviation="Lyr",declaredConstellationName="Lira"),
        CatalogObject("capella","Capella",ObjectKind.STAR,79.17206517,45.99902927,1991.25,75.52,-427.13,77.29,0.08,"HIP 24608",SOURCE,declaredConstellationAbbreviation="Aur",declaredConstellationName="Auriga"),
        CatalogObject("rigel","Rigel",ObjectKind.STAR,78.63446353,-8.20163919,1991.25,1.87,-0.56,4.22,0.18,"HIP 24436",SOURCE,declaredConstellationAbbreviation="Ori",declaredConstellationName="Orión"),
        CatalogObject("betelgeuse","Betelgeuse",ObjectKind.STAR,88.79287161,7.40703634,1991.25,27.33,10.86,7.63,0.45,"HIP 27989",SOURCE,declaredConstellationAbbreviation="Ori",declaredConstellationName="Orión"),
        CatalogObject("achernar","Achernar",ObjectKind.STAR,24.42813204,-57.23666007,1991.25,88.02,-40.08,22.68,0.45,"HIP 7588",SOURCE,declaredConstellationAbbreviation="Eri",declaredConstellationName="Erídano"),
        CatalogObject("hadar","Hadar",ObjectKind.STAR,210.95601898,-60.37297840,1991.25,-33.96,-25.06,6.21,0.61,"HIP 68702",SOURCE,declaredConstellationAbbreviation="Cen",declaredConstellationName="Centauro"),
        CatalogObject("altair","Altair",ObjectKind.STAR,297.69450860,8.86738491,1991.25,536.82,385.54,194.44,0.76,"HIP 97649",SOURCE,declaredConstellationAbbreviation="Aql",declaredConstellationName="Águila"),
        CatalogObject("acrux","Acrux",ObjectKind.STAR,186.64975585,-63.09905586,1991.25,-35.37,-14.73,10.17,0.77,"HIP 60718",SOURCE,declaredConstellationAbbreviation="Cru",declaredConstellationName="Cruz del Sur"),
        CatalogObject("antares","Antares",ObjectKind.STAR,247.35194804,-26.43194608,1991.25,-10.16,-23.21,5.40,1.06,"HIP 80763",SOURCE,declaredConstellationAbbreviation="Sco",declaredConstellationName="Escorpio"),
        CatalogObject("spica","Spica",ObjectKind.STAR,201.29835230,-11.16124491,1991.25,-42.50,-31.73,12.44,0.98,"HIP 65474",SOURCE,declaredConstellationAbbreviation="Vir",declaredConstellationName="Virgo"),
        CatalogObject("aldebaran","Aldebarán",ObjectKind.STAR,68.98000195,16.50976164,1991.25,62.78,-189.36,50.09,0.87,"HIP 21421",SOURCE,declaredConstellationAbbreviation="Tau",declaredConstellationName="Tauro"),
        CatalogObject("pollux","Pólux",ObjectKind.STAR,116.33068263,28.02631031,1991.25,-625.69,-45.95,96.74,1.16,"HIP 37826",SOURCE,declaredConstellationAbbreviation="Gem",declaredConstellationName="Géminis"),
        CatalogObject("regulus","Régulo",ObjectKind.STAR,152.09358075,11.96719513,1991.25,-249.40,4.91,42.09,1.36,"HIP 49669",SOURCE,declaredConstellationAbbreviation="Leo",declaredConstellationName="Leo"),
        CatalogObject("fomalhaut","Fomalhaut",ObjectKind.STAR,344.41177323,-29.62183701,1991.25,329.22,-164.22,130.08,1.17,"HIP 113368",SOURCE,declaredConstellationAbbreviation="PsA",declaredConstellationName="Pez Austral"),
        CatalogObject("deneb","Deneb",ObjectKind.STAR,310.35797270,45.28033423,1991.25,1.56,1.55,1.01,1.25,"HIP 102098",SOURCE,declaredConstellationAbbreviation="Cyg",declaredConstellationName="Cisne"),
        CatalogObject("mimosa","Mimosa",ObjectKind.STAR,191.93049537,-59.68873246,1991.25,-48.24,-12.82,9.25,1.25,"HIP 62434",SOURCE,declaredConstellationAbbreviation="Cru",declaredConstellationName="Cruz del Sur"),
        CatalogObject("pleiades","Pléyades",ObjectKind.EXTENDED_CENTER,56.6008,24.1139,2000.0,catalogId="Mel 22",source="CDS/SIMBAD ICRS ep=J2000 verified 2026-10-19; coordinates cite Tarricq+2021; approximate cluster center",declaredConstellationAbbreviation="Tau",declaredConstellationName="Tauro",coordinateBibliographicCode="2021A&A...647A..19T"),
        CatalogObject("hyades","Híades",ObjectKind.EXTENDED_CENTER,67.4471,16.9481,2000.0,catalogId="Mel 25",source="CDS/SIMBAD ICRS ep=J2000 verified 2026-10-19; coordinates cite Tarricq+2021; approximate cluster center",declaredConstellationAbbreviation="Tau",declaredConstellationName="Tauro",coordinateBibliographicCode="2021A&A...647A..19T"),
        CatalogObject("m44","M44/Pesebre",ObjectKind.EXTENDED_CENTER,130.0542,19.6211,2000.0,catalogId="M 44",source="CDS/SIMBAD ICRS ep=J2000 verified 2026-10-19; coordinates cite Tarricq+2021; approximate cluster center",declaredConstellationAbbreviation="Cnc",declaredConstellationName="Cáncer",coordinateBibliographicCode="2021A&A...647A..19T"),
    )
}
