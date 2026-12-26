import React from 'react';
import { View } from 'react-native';
import { card } from './theme';
import { Button, H2, Muted } from './ui';

// Card readers need the phone's own hardware, and their library does not start in a browser.
export default function CardPay({ onClose }) {
  return <View style={card}><H2>Card payments need the phone app</H2><Muted>Open the app on an Android phone or iPhone to take a card.</Muted><Button kind="soft" title="Back" onPress={onClose} /></View>;
}
