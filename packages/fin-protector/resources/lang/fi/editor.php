<?php

return [
    'panel' => ':panel-paneeli',
    'general' => 'Yleinen',
    'open_all' => 'Avaa kaikki',
    'close_all' => 'Sulje kaikki',
    'types' => [
        'page' => 'sivu',
        'widget' => 'widget',
    ],
    'filters' => [
        'type' => 'Tyyppi',
        'package' => 'Paketti',
        'app' => 'Sovellus',
        'types' => [
            'resource' => 'Resurssi',
            'page' => 'Sivu',
            'widget' => 'Widget',
            'custom' => 'Mukautettu käyttöoikeus',
        ],
    ],
    'disabled' => [
        'character' => 'Ei valittavissa: avaimessa on ”:detail”, jonka spatie lukee erottimeksi tai jokerimerkiksi.',
        'length' => 'Ei valittavissa: avain on pidempi kuin sarakkeeseen mahtuvat :detail merkkiä.',
        'empty' => 'Ei valittavissa: tälle käyttöoikeudelle ei muodostettu avainta.',
        'digits' => 'Ei valittavissa: avain ”:detail” koostuu pelkistä numeroista.',
        'case' => 'Ei valittavissa: avain eroaa avaimesta ”:detail” vain isojen ja pienten kirjainten osalta.',
    ],
    'count' => 'Valittu :selected / :total',
    'count_held' => 'Myönnetty :selected / :total',
    'marks' => [
        'none' => [
            'label' => 'Ei policya',
            'text' => 'Mallilla ei ole policya, joten nämä ruudut eivät vielä ratkaise mitään.',
        ],
        'none-strict' => [
            'label' => 'Ei policya',
            'text' => 'Mallilla ei ole policya, joten nämä ruudut eivät vielä ratkaise mitään. Tämä paneeli käyttää tiukkaa valtuutusta, joten resurssi vastaa virheellä, kunnes mallilla on policy.',
        ],
        'custom' => [
            'label' => 'Mukautettu policy',
            'text' => 'Policylla on omia sääntöjä, joten valinta ei välttämättä ole koko vastaus.',
        ],
        'unenforced' => [
            'label' => 'Ei valvota',
            'text' => 'Mikään ei tarkista tätä käyttöoikeutta, joten tämä ruutu ei vielä ratkaise mitään.',
        ],
        'detail' => [
            'missing-method' => 'Policy-metodi puuttuu: :abilities',
            'key-not-named' => 'Policy-metodi ei tarkista tätä käyttöoikeutta: :abilities',
            'before' => 'Policyssa on before()-metodi, joka voi vastata ensin.',
        ],
    ],
    'access' => [
        'label' => 'Pääsy paneeliin',
        'closed' => 'Tämä rooli ei voi avata tätä paneelia.',
    ],
    'shared' => [
        'label' => 'Jaettu',
        'all' => 'Jaettu: :panels',
        'some' => '{1} Jaettu (:panels): :abilities|[2,*] Jaettu (:panels): :abilities',
        'same' => 'Sama käyttöoikeus kuin :names',
        'same_some' => 'Sama käyttöoikeus kuin :names: :abilities',
    ],
    'unlisted' => 'Tällä roolilla on myös :count käyttöoikeus, jota ei ole lueteltu tässä|Tällä roolilla on myös :count käyttöoikeutta, joita ei ole lueteltu tässä',
    'collisions' => [
        'heading' => ':count käyttöoikeus on määritelty useammin kuin kerran|:count käyttöoikeutta on määritelty useammin kuin kerran',
        'same_key' => '{2} :names ovat yksi ja sama käyttöoikeus, :key. Kun valitset yhden, myös toinen valitaan.|[3,*] :names ovat yksi ja sama käyttöoikeus, :key. Kun valitset yhden, myös muut valitaan.',
        'same_key_custom' => '{2} :names ovat yksi ja sama käyttöoikeus, :key. Rooli, jolla se on, saa molemmat.|[3,*] :names ovat yksi ja sama käyttöoikeus, :key. Rooli, jolla se on, saa ne kaikki.',
        'case_only' => ':keys eroavat toisistaan vain isojen ja pienten kirjainten osalta. Tietokanta, joka vertaa nimiä kirjainkoosta välittämättä, pitää ne yhtenä käyttöoikeutena, joten niiden ruutuja ei voi valita.',
        'ability_name' => '{0} Kuka tahansa, jolla on :key, läpäisee jokaisen :ability-tarkistuksen, sanoipa policy mitä tahansa.|{1} Kuka tahansa, jolla on :key, läpäisee :ability-tarkistuksen mallissa :models, sanoipa sen policy mitä tahansa.|[2,*] Kuka tahansa, jolla on :key, läpäisee :ability-tarkistuksen malleissa :models, sanoivatpa niiden policyt mitä tahansa.',
        'names' => [
            'resource' => ':label',
            'page' => ':label (sivu)',
            'widget' => ':label (widget)',
            'plugin' => 'lisäosan :plugin mukautettu käyttöoikeus',
            'config' => 'konfiguraation mukautettu käyttöoikeus',
        ],
        'list' => [
            'glue' => ', ',
            'last' => ' ja ',
        ],
        'fix' => [
            'heading' => 'Näin korjaat käyttöoikeuden, joka on määritelty useammin kuin kerran',
            'same_key' => ':key: kiinnitä yhdelle niistä oma avain asetuksella key: tai keys: sen attribuutissa tai konfiguraation kohdassa overrides.',
            'case_only' => ':keys: kiinnitä molemmille sama kirjoitusasu tai yhdelle niistä eri avain.',
            'ability_name' => ':key: anna käyttöoikeudelle avain, joka ei ole minkään toiminnon nimi, jotta se ei vastaa mihinkään policy-tarkistukseen.',
        ],
    ],
    'findings' => [
        'none' => 'Ei virheitä käyttöoikeusmäärityksissä (näkyy, koska debug-tila on päällä)',
        'heading' => ':count virhe käyttöoikeusmäärityksissä (näkyy, koska debug-tila on päällä)|:count virhettä käyttöoikeusmäärityksissä (näkyy, koska debug-tila on päällä)',
    ],
    'validation' => [
        'list' => 'Käyttöoikeuksia ei lähetetty listana.',
        'not_offered' => 'Käyttöoikeuksissa on avain, jota tälle roolille ei tarjottu: :keys.|Käyttöoikeuksissa on avaimia, joita tälle roolille ei tarjottu: :keys.',
        'not_offered_more' => 'Käyttöoikeuksissa on avaimia, joita tälle roolille ei tarjottu: :keys ja :count lisää.',
        'other_spelling' => 'Tietokannassa on valittu käyttöoikeus toisella kirjoitusasulla, ja tietokanta vertaa nimiä kirjainkoosta välittämättä, joten sitä ei voi antaa valittuna: :names.|Tietokannassa on valittuja käyttöoikeuksia toisella kirjoitusasulla, ja tietokanta vertaa nimiä kirjainkoosta välittämättä, joten niitä ei voi antaa valittuina: :names.',
        'no_guard' => 'Tällä roolilla ei ole guardia, joten sille ei voi antaa käyttöoikeuksia tässä. Anna roolille ensin guard.',
    ],
];
