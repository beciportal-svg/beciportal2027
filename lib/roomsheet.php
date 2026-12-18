<?php
/* The BECI room list, taken from the room sheet (APIBECI Room, 2023 tabs).
   [campus, building, room type, beds per room, [room number => M | F | '' (anyone)]]
   EOP Dormitories: 2nd floor for male, 3rd and 4th floor for female. Mansion: 5th floor male, 6th floor female.
   City: 719–721 are left out (used as the VP's room and staff offices in the sheet). Sparta has no room types in the sheet. */
const ROOM_SHEET = [
    ['EOP', 'EOP Dormitories', 'Twin', 2, ['202' => 'M', '203' => 'M', '204' => 'M', '205' => 'M', '206' => 'M', '208' => 'M']],
    ['EOP', 'EOP Dormitories', 'Triple', 3, ['201' => 'M', '207' => 'M', '301' => 'F', '307' => 'F']],
    ['EOP', 'EOP Dormitories', 'Regular Single', 1, ['302' => 'F', '303' => 'F', '304' => 'F', '305' => 'F', '306' => 'F', '308' => 'F', '401' => 'F']],
    ['EOP', 'EOP Dormitories', 'Quad', 4, ['402' => 'F', '403' => 'F', '404' => 'F']],
    ['EOP', 'EOP Mansion', 'Master Single', 1, ['501' => 'M', '502' => 'M', '503' => 'M', '602' => 'F', '605' => 'F', '606' => 'F', '702' => '']],
    ['EOP', 'EOP Mansion', 'Regular Single', 1, ['501-A' => 'M', '501-B' => 'M', '502-A' => 'M', '502-B' => 'M', '503-A' => 'M', '503-B' => 'M', '504-A' => 'M', '504-B' => 'M', '705' => '']],
    ['EOP', 'EOP Mansion', 'Twin', 2, ['603' => 'F', '604' => 'F']],
    ['EOP', 'EOP Mansion', 'Triple', 3, ['601' => 'F', '703' => '']],
    ['EOP', 'EOP Mansion', 'Quad', 4, ['701' => '']],
    ['City', 'Semi rooms', 'Semi-Master Single', 1, ['701-A' => '', '703-A' => '', '707-A' => '', '709-A' => '', '711-A' => '', '713-A' => '']],
    ['City', 'Semi rooms', 'Semi Single', 1, ['701-B' => '', '703-B' => '', '707-B' => '', '709-B' => '', '711-B' => '', '713-B' => '']],
    ['City', 'Studio rooms', 'Studio Single', 1, ['820-A' => '', '820-B' => '', '321' => '']],
    ['City', 'Studio rooms', 'Studio Twin', 2, ['705' => '', '706' => '', '715' => '', '801' => '', '802' => '', '803' => '', '804' => '', '807' => '', '808' => '', '813' => '', '814' => '', '817' => '', '818' => '', '819' => '']],
    ['City', 'Studio rooms', 'Studio Quad', 4, ['805' => '', '806' => '', '815' => '', '816' => '']],
];
