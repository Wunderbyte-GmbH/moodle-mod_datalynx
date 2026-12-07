<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * German strings for datalynxfield_time.
 *
 * @package datalynxfield_time
 * @copyright 2026 onwards The datalynx contributors
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['browserinputfrom'] = 'Bitte geben Sie ein Datum ab {$a->from} ein.';
$string['browserinputinvalid'] = 'Bitte geben Sie ein gültiges Datum ein.';
$string['browserinputplaceholder'] = 'JJJJ-MM-TT';
$string['browserinputplaceholdertime'] = 'JJJJ-MM-TT hh:mm';
$string['browserinputrange'] = 'Bitte geben Sie ein Datum zwischen {$a->from} und {$a->to} ein.';
$string['browserinputto'] = 'Bitte geben Sie ein Datum bis {$a->to} ein.';
$string['dateformat'] = 'Datumsformat';
$string['dateformat_help'] = 'PHP-Datumsformat (z. B. %%d %%B %%Y) oder "timestamp".';
$string['dateonly'] = 'Nur Datum';
$string['dateonly_help'] = 'Wählen Sie diese Option, um nur den Datumsteil des Feldwerts anzuzeigen und beim Bearbeiten nur ein Datum auswählen zu lassen.';
$string['day'] = 'Tag';
$string['displayformat'] = 'Anzeigeformat';
$string['displayformat_help'] = 'Sie können ein eigenes Anzeigeformat für den Feldwert festlegen. Die Formatoptionen finden Sie unter
 <a href="https://php.net/manual/de/function.strftime.php">PHP-strftime-Format</a>.';
$string['fromtimestamp'] = 'Aus Zeitstempel: ';
$string['hour'] = 'Stunde';
$string['inputstyle'] = 'Eingabeart';
$string['inputstyle_browser'] = 'Datumsfeld des Browsers';
$string['inputstyle_dropdowns'] = 'Auswahllisten für Tag, Monat und Jahr';
$string['inputstyle_help'] = 'Wie das Datum eingegeben wird.

* Moodle-Datumsauswahl: Auswahllisten für Tag, Monat und Jahr mit dem Kontrollkästchen „Aktivieren“. Nach dem Aktivieren zeigen sie das heutige Datum.
* Auswahllisten für Tag, Monat und Jahr: drei Auswahllisten, die leer beginnen.
* Datumsfeld des Browsers: ein Feld, das leer beginnt; das Datum wird eingetippt oder im Kalender gewählt, Mobilgeräte zeigen ihre eigene Datumsauswahl. Der Browser zeigt das Datum im Format seiner eigenen Sprache. Ein Pflichtfeld meldet, solange kein Datum eingegeben ist, dass ein Wert fehlt; ein voreingestelltes Datum kann so nicht versehentlich gespeichert werden.';
$string['inputstyle_selector'] = 'Moodle-Datumsauswahl';
$string['minute'] = 'Minute';
$string['month'] = 'Monat';
$string['pluginname'] = 'Zeit';
$string['privacy:metadata'] = 'Zeitstempel speichern keine personenbezogenen Daten.';
$string['startyear'] = 'Startjahr';
$string['startyear_help'] = 'Jahreszahl (JJJJ). Dieser Wert bestimmt das kleinste Jahr in der Datums-/Zeitauswahl im Bearbeitungsmodus. 0 oder leer lassen, um die Moodle-Voreinstellung zu verwenden.';
$string['stopyear'] = 'Endjahr';
$string['stopyear_help'] = 'Jahreszahl (JJJJ). Dieser Wert bestimmt das größte Jahr in der Datums-/Zeitauswahl im Bearbeitungsmodus. 0 oder leer lassen, um die Moodle-Voreinstellung zu verwenden.';
$string['year'] = 'Jahr';
