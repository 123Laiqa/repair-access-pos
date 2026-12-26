import React from 'react';
import { View } from 'react-native';
import { Muted } from '../full/kit';

// In a browser (tests only) the POS page itself is not shown: it opens on a phone.
export default function PosPage({ to }) { return <View style={{ padding: 16 }}><Muted>POS page {to} opens here on the phone.</Muted></View>; }
