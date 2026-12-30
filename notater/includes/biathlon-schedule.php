<?php
/**
 * Remaining biathlon World Cup and World Championship races, season 2026/27.
 *
 * Danish time, as published on 30 December 2026. IBU offers no open feed, so
 * changed times and new seasons must be entered here.
 *
 * @package Notater
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$notater_sprint_m   = 'Sprint herrer 10 km';
$notater_sprint_w   = 'Sprint damer 7,5 km';
$notater_pursuit_m  = 'Jagtstart herrer 12,5 km';
$notater_pursuit_w  = 'Jagtstart damer 10 km';
$notater_relay_m    = 'Stafet herrer 4 x 7,5 km';
$notater_relay_w    = 'Stafet damer 4 x 6 km';
$notater_mass_m     = 'Fællesstart herrer 15 km';
$notater_mass_w     = 'Fællesstart damer 12,5 km';
$notater_single_mix = 'Single mixed stafet';
$notater_mixed      = 'Mixed stafet';
$notater_indiv_m    = 'Individuel herrer 20 km';
$notater_indiv_w    = 'Individuel damer 15 km';

return array(
	array( '2027-01-02 11:25', 'Pokljuka', $notater_sprint_m ),
	array( '2027-01-02 14:10', 'Pokljuka', $notater_sprint_w ),
	array( '2027-01-03 11:35', 'Pokljuka', $notater_relay_m ),
	array( '2027-01-03 14:15', 'Pokljuka', $notater_relay_w ),
	array( '2027-01-06 14:15', 'Ruhpolding', $notater_relay_w ),
	array( '2027-01-07 14:15', 'Ruhpolding', $notater_relay_m ),
	array( '2027-01-08 14:15', 'Ruhpolding', $notater_sprint_w ),
	array( '2027-01-09 14:30', 'Ruhpolding', $notater_sprint_m ),
	array( '2027-01-10 12:00', 'Ruhpolding', $notater_pursuit_w ),
	array( '2027-01-10 14:45', 'Ruhpolding', $notater_pursuit_m ),
	array( '2027-01-14 14:15', 'Antholz', $notater_indiv_m ),
	array( '2027-01-15 14:15', 'Antholz', $notater_indiv_w ),
	array( '2027-01-16 11:45', 'Antholz', $notater_single_mix ),
	array( '2027-01-16 14:30', 'Antholz', $notater_mixed ),
	array( '2027-01-17 12:45', 'Antholz', $notater_mass_m ),
	array( '2027-01-17 15:00', 'Antholz', $notater_mass_w ),
	array( '2027-01-21 16:30', 'Nove Mesto', $notater_sprint_w ),
	array( '2027-01-22 16:30', 'Nove Mesto', $notater_sprint_m ),
	array( '2027-01-23 14:45', 'Nove Mesto', $notater_mass_w ),
	array( '2027-01-23 17:00', 'Nove Mesto', $notater_relay_m ),
	array( '2027-01-24 14:35', 'Nove Mesto', $notater_relay_w ),
	array( '2027-01-24 17:10', 'Nove Mesto', $notater_mass_m ),
	array( '2027-02-10 16:10', 'VM i Otepää', $notater_mixed ),
	array( '2027-02-12 16:30', 'VM i Otepää', $notater_sprint_m ),
	array( '2027-02-13 17:00', 'VM i Otepää', $notater_sprint_w ),
	array( '2027-02-14 16:05', 'VM i Otepää', $notater_pursuit_m ),
	array( '2027-02-14 18:30', 'VM i Otepää', $notater_pursuit_w ),
	array( '2027-02-16 17:10', 'VM i Otepää', $notater_single_mix ),
	array( '2027-02-17 17:10', 'VM i Otepää', $notater_indiv_m ),
	array( '2027-02-18 17:10', 'VM i Otepää', $notater_indiv_w ),
	array( '2027-02-19 17:30', 'VM i Otepää', $notater_relay_m ),
	array( '2027-02-20 17:30', 'VM i Otepää', $notater_relay_w ),
	array( '2027-02-21 15:45', 'VM i Otepää', $notater_mass_m ),
	array( '2027-02-21 18:10', 'VM i Otepää', $notater_mass_w ),
	array( '2027-03-04 14:45', 'Oberhof', $notater_sprint_m ),
	array( '2027-03-05 14:10', 'Oberhof', $notater_sprint_w ),
	array( '2027-03-06 13:45', 'Oberhof', $notater_pursuit_m ),
	array( '2027-03-06 16:00', 'Oberhof', $notater_pursuit_w ),
	array( '2027-03-07 12:45', 'Oberhof', $notater_relay_m ),
	array( '2027-03-07 15:50', 'Oberhof', $notater_relay_w ),
	array( '2027-03-11 16:10', 'Östersund', $notater_indiv_w ),
	array( '2027-03-12 16:10', 'Östersund', $notater_indiv_m ),
	array( '2027-03-13 14:30', 'Östersund', $notater_single_mix ),
	array( '2027-03-13 17:10', 'Östersund', $notater_mixed ),
	array( '2027-03-14 14:30', 'Östersund', $notater_mass_w ),
	array( '2027-03-14 17:10', 'Östersund', $notater_mass_m ),
	array( '2027-03-18 16:30', 'Oslo', $notater_sprint_m ),
	array( '2027-03-19 16:30', 'Oslo', $notater_sprint_w ),
	array( '2027-03-20 14:45', 'Oslo', $notater_pursuit_m ),
	array( '2027-03-20 17:00', 'Oslo', $notater_pursuit_w ),
	array( '2027-03-21 13:30', 'Oslo', $notater_mass_m ),
	array( '2027-03-21 16:00', 'Oslo', $notater_mass_w ),
);
