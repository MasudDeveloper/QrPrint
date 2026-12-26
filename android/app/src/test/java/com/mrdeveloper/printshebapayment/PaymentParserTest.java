package com.mrdeveloper.printshebapayment;

import static org.junit.Assert.assertEquals;
import static org.junit.Assert.assertFalse;
import static org.junit.Assert.assertNull;
import static org.junit.Assert.assertTrue;

import org.junit.Test;

public class PaymentParserTest {

    private static final String BKASH = "You have received Tk 1,020.50 from 01711223344. Ref . Fee Tk 0.00. Balance Tk 5,550.00. TrxID BLA892K123 at 12/10/2026 14:30";
    private static final String NAGAD = "Money Received.\nAmount: Tk 30.00. Sender: 01811223344. TxnID: 72HJ91KL. Balance: Tk 1,200.00.";

    @Test
    public void readsReceivedPayments() {
        PaymentParser.ParsedPayment bkash = PaymentParser.parse("bkash", BKASH);
        assertTrue(bkash.isValid);
        assertEquals(1020.50, bkash.amount, 0.001);
        assertEquals("BLA892K123", bkash.trxId);
        assertEquals("01711223344", bkash.senderPhone);

        PaymentParser.ParsedPayment nagad = PaymentParser.parse("nagad", NAGAD);
        assertTrue(nagad.isValid);
        assertEquals(30.00, nagad.amount, 0.001);
        assertEquals("72HJ91KL", nagad.trxId);
        assertEquals("01811223344", nagad.senderPhone);
    }

    @Test
    public void ignoresMoneyGoingOut() {
        assertFalse(PaymentParser.parse("bkash", "Send Money Tk 500.00 to 01711223344 successful. Fee Tk 5.00. Balance Tk 100.00. TrxID BLA892K124 at 12/10/2026").isValid);
        assertFalse(PaymentParser.parse("bkash", "Cash Out Tk 500.00 to 01711223344 successful. TrxID BLA892K125").isValid);
        assertFalse(PaymentParser.parse("bkash", "Your bKash verification code is 123456").isValid);
        assertFalse(PaymentParser.parse(null, BKASH).isValid);
    }

    @Test
    public void trustsOnlyOfficialSenders() {
        assertEquals("bkash", PaymentParser.officialMethod("com.google.android.apps.messaging", true, "bKash"));
        assertEquals("nagad", PaymentParser.officialMethod("com.google.android.apps.messaging", true, "NAGAD"));
        assertEquals("bkash", PaymentParser.officialMethod("com.bKash.customerapp", false, "Payment"));

        assertNull(PaymentParser.officialMethod("com.google.android.apps.messaging", true, "+8801711111111"));
        assertNull(PaymentParser.officialMethod("com.google.android.apps.messaging", true, "bKash Offer"));
        assertNull(PaymentParser.officialMethod("com.whatsapp", false, "bKash"));
        assertNull(PaymentParser.officialMethod("com.evil.bkash.fake", false, "bKash"));
    }
}
