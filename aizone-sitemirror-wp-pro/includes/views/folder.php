<?php defined('ABSPATH') || exit; ?>
<svg viewBox="0 0 240 184" class="sm-folder" fill="none" xmlns="http://www.w3.org/2000/svg" focusable="false" aria-hidden="true">
    <defs>
        <linearGradient id="sm-back" x2="0" y2="1"><stop stop-color="#65c9ff"/><stop offset=".55" stop-color="#017be9"/><stop offset="1" stop-color="#035ac8"/></linearGradient>
        <linearGradient id="sm-front" x2=".12" y2="1"><stop stop-color="#a4e6ff"/><stop offset=".32" stop-color="#63c6ff"/><stop offset="1" stop-color="#2390f6"/></linearGradient>
        <linearGradient id="sm-rim" x2="0" y2="1"><stop stop-color="white"/><stop offset=".58" stop-color="#88dcff"/><stop offset="1" stop-color="#1388e8"/></linearGradient>
        <linearGradient id="sm-paper" x2="0" y2="1"><stop stop-color="#fff"/><stop offset=".58" stop-color="#f3f7fc"/><stop offset="1" stop-color="#c0dafa"/></linearGradient>
        <linearGradient id="sm-sky" x2=".17" y2="1"><stop stop-color="#4287f7"/><stop offset=".64" stop-color="#98dfff"/><stop offset="1" stop-color="#d5f6ff"/></linearGradient>
        <linearGradient id="sm-hill" x2=".15" y2="1"><stop stop-color="#167eca"/><stop offset=".7" stop-color="#0b56ac"/><stop offset="1" stop-color="#063d97"/></linearGradient>
        <linearGradient id="sm-frost" x2=".98" y2=".1"><stop stop-color="#fff" stop-opacity=".2"/><stop offset=".51" stop-color="#fff" stop-opacity="0"/><stop offset="1" stop-color="#9deaff" stop-opacity=".32"/></linearGradient>
        <radialGradient id="sm-ground"><stop stop-color="#285497" stop-opacity=".32"/><stop offset="1" stop-color="#2366bf" stop-opacity="0"/></radialGradient>
        <filter id="sm-shadow" x="-30%" y="-35%" width="160%" height="190%"><feDropShadow dx="0" dy="4" stdDeviation="5" flood-color="#0b477d" flood-opacity=".2"/></filter>
        <filter id="sm-lip" x="-15%" y="-25%" width="130%" height="145%"><feDropShadow dx="0" dy="-2" stdDeviation="3.1" flood-color="#024f9a" flood-opacity=".23"/></filter>
        <clipPath id="sm-view"><rect x="68" y="42" width="104" height="66" rx="6"/></clipPath>
    </defs>
    <ellipse cx="120" cy="165" rx="105" ry="15" fill="url(#sm-ground)"/>
    <path d="M37 56Q37 44 49 44H84C96 44 99 55 111 55H191Q203 55 203 67V147Q203 161 189 161H51Q37 161 37 147Z" fill="url(#sm-back)" stroke="#2296ea"/>
    <path d="M40 67V56Q40 47 49 47H83C95 47 98 58 110 58H190Q200 58 200 67" stroke="white" opacity=".51"/>
    <g class="sm-papers">
        <g filter="url(#sm-shadow)">
            <g transform="rotate(-12 95 107)">
                <rect x="55" y="32" width="94" height="106" rx="10" fill="url(#sm-paper)" stroke="#c8d9ee"/>
                <path d="M65 47h32M65 55h32M65 63h32M65 71h32" stroke="#bcd4f0" stroke-width="3" stroke-linecap="round"/>
            </g>
            <g transform="rotate(13 150 106)">
                <rect x="95" y="30" width="92" height="104" rx="10" fill="url(#sm-paper)" stroke="#c8d9ee"/>
                <path d="M153 47h23m-23 8h23m-23 8h23m-23 8h23" stroke="#bdcfeb" stroke-width="3" stroke-linecap="round"/>
            </g>
        </g>
        <g filter="url(#sm-shadow)">
            <rect x="61" y="14" width="118" height="122" rx="12" fill="url(#sm-paper)" stroke="#d5e2f3"/>
            <rect x="62.6" y="15.5" width="114.8" height="119" rx="11" stroke="white" stroke-width="1.6"/>
            <circle cx="73.5" cy="28" r="3.1" fill="#ff776d"/><circle cx="83.5" cy="28" r="3.1" fill="#ffc149"/><circle cx="93.5" cy="28" r="3.1" fill="#47ce83"/>
            <rect x="105" y="25" width="62" height="6.3" rx="3" fill="#e1eafa"/>
            <g clip-path="url(#sm-view)">
                <path d="M67 41h106v68H67z" fill="url(#sm-sky)"/><circle cx="149" cy="57" r="8" fill="#fffaca"/>
                <path d="m63 87 21-26 23 23 17-18 25 16 16-16 21 21v31H66Z" fill="#6cbae9"/>
                <path d="m76 95 33-41q2-2 4 0l21 25 5-4 26 24z" fill="url(#sm-hill)"/>
                <path d="m94 73 15-19q2-2 4 0l15 18-10-6-5 4-7-6-4 6-3-2z" fill="#effcff"/>
                <path d="M66 70q22 4 40 20 18-8 32-7 18-13 38-10v37H68Z" fill="#33a89f"/>
                <path d="M63 78q18 2 39 13t71-9v26H64Z" fill="#217da8"/>
            </g>
        </g>
    </g>
    <g filter="url(#sm-lip)">
        <path d="M31 99q-1-12 11-12h54q8 0 14-5l5-4q6-5 14-5h69q13 0 12 12l-6 64q-1 13-14 13H50q-13 0-14-13Z" fill="url(#sm-front)" stroke="#249aef" stroke-width="1"/>
        <path d="M32 99q-1-11 10-11h54q8 0 15-5l5-4q6-5 13-5h69q12 0 11 11l-6 64q-1 12-13 12H50q-12 0-13-12Z" fill="url(#sm-frost)" stroke="url(#sm-rim)" stroke-width="2"/>
    </g>
    <g stroke="#fff" stroke-opacity=".91" stroke-width="4.1" stroke-linecap="round" stroke-linejoin="round">
        <path d="m109 114-9 9 9 9m22-18 9 9-9 9m-7-23-8 28"/>
    </g>
</svg>
