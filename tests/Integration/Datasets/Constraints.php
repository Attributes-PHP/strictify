<?php

declare(strict_types=1);

dataset('valid ipv4', [
    '0.0.0.0',
    '255.255.255.255',
    '1.2.3.4',
    '10.0.0.255',
]);

dataset('invalid ipv4', [
    '256.0.0.1',      // octet above 255
    '1.2.3.4.5',      // five parts
    '1.2.3',          // three parts
    '01.2.3.4',       // leading zero in a multi-char part
    '1.2.3.04',       // leading zero in the last part
    '1234.1.1.1',     // part longer than 3 chars
    '1..2.3',         // empty part
    '.1.2.3',         // leading dot
    '1.2.3.',         // trailing dot
    'a.b.c.d',        // non-numeric
    '',               // empty
]);

dataset('valid ipv6', [
    '::',
    '::1',
    '1::',
    '1:2:3:4:5:6:7:8',
    '2001:db8::ff00:42:8329',
    '::ffff:192.168.0.1',  // embedded IPv4
    'fe80:0:0:0:0:0:0:1',
]);

dataset('invalid ipv6', [
    '1:2:3:4:5:6:7:8:9',   // nine groups
    '12345::',             // hextet longer than 4 chars
    'gg::1',               // non-hex group
    '1::2::3',             // double compression
    '1:2:',                // trailing single colon
    ':1:2',                // leading single colon
    '1:2:3:4:5:6:192.168.0.1:9', // too many groups with embedded IPv4
    str_repeat('1', 46).'::',    // longer than 45 chars
]);

