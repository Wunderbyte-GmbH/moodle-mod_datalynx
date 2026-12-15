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
 * German strings for datalynxfield_textarea.
 *
 * @package datalynxfield_textarea
 * @copyright 2026 onwards The datalynx contributors
 * @license http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$string['charcountcount'] = '{$a->count} Zeichen, mindestens {$a->min}.';
$string['charcountinfoboth'] = 'Zwischen {$a->min} und {$a->max} Zeichen (inkl. Leerzeichen).';
$string['charcountinfomax'] = 'Höchstens {$a->max} Zeichen (inkl. Leerzeichen).';
$string['charcountinfomin'] = 'Mindestens {$a->min} Zeichen (inkl. Leerzeichen).';
$string['charcountmax'] = 'Maximale Zeichenanzahl';
$string['charcountmax_help'] = 'Einträge mit mehr Zeichen können nicht gespeichert werden. Jedes Zeichen zählt, auch Leerzeichen; ein Zeilenumbruch zählt als ein Zeichen, Leerzeichen am Anfang und Ende zählen nicht. Beim Schreiben zeigt ein Zähler unter dem Feld, wie viele Zeichen noch frei sind. Über die Grenze hinaus kann weiter getippt oder eingefügt werden, es wird also nichts abgeschnitten. Leer lassen oder 0 eingeben für keine Begrenzung.';
$string['charcountmaxerror'] = 'Bitte verwenden Sie höchstens {$a->max} Zeichen (derzeit {$a->count}).';
$string['charcountmin'] = 'Minimale Zeichenanzahl';
$string['charcountmin_help'] = 'Einträge mit weniger Zeichen können nicht gespeichert werden. Gezählt wird wie beim Maximum. Ein leeres Feld wird nur abgelehnt, wenn das Feld verpflichtend ist. Leer lassen oder 0 eingeben für kein Minimum.';
$string['charcountminerror'] = 'Bitte verwenden Sie mindestens {$a->min} Zeichen (derzeit {$a->count}).';
$string['charcountremaining'] = 'Noch {$a->remaining} von {$a->max} Zeichen.';
$string['charcounttoomany'] = '{$a->over} Zeichen zu viel. Höchstens {$a->max} Zeichen.';
$string['charcounttoomanyone'] = '1 Zeichen zu viel. Höchstens {$a->max} Zeichen.';
$string['cols'] = 'Spalten';
$string['fieldformatmaxlength'] = 'Länge des Auszugs (Zeichen)';
$string['fieldformatmaxlength_help'] = 'Erzeugt einen Auszug: In Ansichten werden nur die ersten N Zeichen des Textes gezeigt, gefolgt von Auslassungspunkten (…). Das betrifft nur die Anzeige – der vollständige Text bleibt gespeichert und kann bearbeitet werden. Leer lassen oder 0 eingeben, um den ganzen Text anzuzeigen.';
$string['pluginname'] = 'Textbereich';
$string['privacy:metadata'] = 'Textbereiche speichern keine personenbezogenen Daten.';
$string['rows'] = 'Zeilen';
$string['wordcountmax'] = 'Maximale Wortanzahl';
$string['wordcountmax_help'] = 'Einträge mit mehr Wörtern können nicht gespeichert werden. Leer lassen oder 0 eingeben für keine Begrenzung.';
$string['wordcountmaxerror'] = 'Bitte verwenden Sie höchstens {$a->max} Wörter (derzeit {$a->count}).';
$string['wordcountmin'] = 'Minimale Wortanzahl';
$string['wordcountmin_help'] = 'Einträge mit weniger Wörtern können nicht gespeichert werden. Ein leeres Feld wird nur abgelehnt, wenn das Feld verpflichtend ist. Leer lassen oder 0 eingeben für kein Minimum.';
$string['wordcountminerror'] = 'Bitte verwenden Sie mindestens {$a->min} Wörter (derzeit {$a->count}).';
$string['wordcountshow'] = 'Wortzähler anzeigen';
