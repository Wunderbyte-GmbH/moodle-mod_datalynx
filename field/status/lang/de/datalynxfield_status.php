<?php
// This file is part of mod_datalynx for Moodle - http://moodle.org/
//
// It is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// It is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * German strings for the status Datalynx field.
 *
 * @package    datalynxfield_status
 * @copyright  2026 Wunderbyte GmbH
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['fieldformatcheckboxlabel'] = 'Beschriftung der Checkbox';
$string['fieldformatcheckboxlabel_help'] = 'Der Text neben der Checkbox, z. B. „Ich reiche meinen Antrag verbindlich ein.“ Er bleibt gleich, ob die Checkbox angehakt ist oder nicht. Mehrsprachige Tags funktionieren. Leer lassen für „Antrag verbindlich einreichen“.';
$string['fieldformatdisplay'] = 'Darstellung in Formularen';
$string['fieldformatdisplay_help'] = 'Wie ##status:<Formatname>## in einem Formular wirkt.

* **Schalter**: der Schalter Entwurf / finale Abgabe, wie ##status##.
* **Checkbox**: eine normale Checkbox mit fester Beschriftung und ohne Text darunter. Ohne Haken wird der Eintrag als Entwurf gespeichert, mit Haken final abgegeben.
* **Versteckt: als Entwurf speichern**: Es wird nichts angezeigt; beim Speichern des Formulars wird der Eintrag als Entwurf gespeichert. Setzen Sie es in das erste Formular eines neuen Eintrags, dann ist der Eintrag ab dem ersten Speichern ein Entwurf und andere sehen ihn erst nach der finalen Abgabe.
* **Versteckt: als finale Abgabe speichern**: Es wird nichts angezeigt; beim Speichern des Formulars wird der Eintrag final abgegeben.

Eine finale Abgabe wird durch ein Formular nie wieder zum Entwurf. Außerhalb von Formularen zeigen die versteckten Formate nichts an. Die Formate mit den Namen *draft* und *final* sind versteckte Formate und funktionieren, ohne dass man sie anlegt.';
$string['fieldformatdisplaycheckbox'] = 'Checkbox (angehakt = finale Abgabe)';
$string['fieldformatdisplaydraft'] = 'Versteckt: als Entwurf speichern';
$string['fieldformatdisplayfinal'] = 'Versteckt: als finale Abgabe speichern';
$string['fieldformatdisplayswitch'] = 'Schalter (Entwurf / finale Abgabe)';
$string['fieldformatrequirechecked'] = 'Für die endgültige Abgabe benötigte Checkboxen';
$string['fieldformatrequirechecked_help'] = 'Der Eintrag kann mit diesem Format nur endgültig abgegeben werden, wenn diese Checkbox-Felder angehakt und gespeichert sind. Speichern als Entwurf ist immer möglich.

Gedacht für Checkboxen in **anderen Views**, z. B. eine verpflichtende Bestätigung in einem früheren Schritt eines mehrstufigen Formulars: Der Schritt lässt sich nur mit allen Pflichtfeldern speichern, ein gespeicherter Haken zeigt also, dass der Schritt abgeschlossen wurde. Es zählt nur der gespeicherte Wert; ein mit der Abgabe gesendeter Haken zählt nicht. Eine Checkbox in derselben View wie der Status wird einfach über ein Verhalten verpflichtend gemacht.

Die eingebauten Tags ##status##, ##status:draft## und ##status:final## prüfen nichts; legen Sie ein Status-Format an, z. B. *abgabe*, und verwenden Sie ##status:abgabe##.';
$string['fieldformatrequiremessage'] = 'Meldung, wenn eine Checkbox nicht angehakt ist';
$string['fieldformatrequiremessage_help'] = 'Wird beim Status angezeigt, wenn die endgültige Abgabe abgelehnt wird, z. B. „Bitte speichern Sie zuerst Schritt 3 vollständig.“ Multilang-Tags funktionieren. Leer lassen für eine Standardmeldung, die die nicht angehakten Checkboxen nennt.';
$string['finalsubmissionblocked'] = 'Die endgültige Abgabe ist noch nicht möglich. Nicht bestätigt: {$a}';
$string['pluginname'] = 'Datalynx Status-Feld';
$string['privacy:metadata'] = 'Das Statusfeld speichert selbst keine Daten. Der Status ist Teil des Eintrags, den mod_datalynx exportiert und löscht.';
