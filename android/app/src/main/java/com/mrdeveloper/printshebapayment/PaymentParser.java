package com.mrdeveloper.printshebapayment;

import java.util.Locale;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

/**
 * Turns an official bKash / Nagad "money received" message into a payment.
 * Anything else, including money going out and messages from other senders, is ignored.
 */
public class PaymentParser {

    // "received ... Tk 1,250.00": the first amount after the word, never the fee or the balance
    private static final Pattern RECEIVED_AMOUNT = Pattern.compile(
            "\\breceived\\b.*?\\bTk\\.?\\s*([0-9][0-9,]*(?:\\.[0-9]+)?)", Pattern.CASE_INSENSITIVE | Pattern.DOTALL);
    private static final Pattern TRX_ID = Pattern.compile(
            "\\b(?:TrxID|TxnID)\\b\\s*:?\\s*([A-Za-z0-9]{6,20})\\b", Pattern.CASE_INSENSITIVE);
    private static final Pattern SENDER_PHONE = Pattern.compile(
            "(?:from|sender)\\s*:?\\s*(?:\\+?88)?(01[0-9]{9})\\b", Pattern.CASE_INSENSITIVE);

    public static class ParsedPayment {
        public String method; // bkash, nagad
        public double amount;
        public String senderPhone;
        public String trxId;
        public boolean isValid;

        @Override
        public String toString() {
            return (method != null ? method.toUpperCase(Locale.ROOT) : "?") + ": ৳" + amount + " | TrxID: " + trxId + " | From: " + senderPhone;
        }
    }

    /**
     * Which wallet a notification officially comes from, or null.
     *
     * @param packageName app that posted the notification
     * @param isSmsApp    whether that app is the phone's SMS app
     * @param title       notification title; for an SMS this is the sender
     */
    public static String officialMethod(String packageName, boolean isSmsApp, String title) {
        if ("com.bKash.customerapp".equals(packageName) || "com.bkash.businessapp".equals(packageName)) {
            return "bkash";
        }
        if ("com.konasl.nagad".equals(packageName) || "com.konasl.nagad.merchant".equals(packageName)) {
            return "nagad";
        }
        if (!isSmsApp || title == null) {
            return null;
        }

        switch (title.trim().toLowerCase(Locale.ROOT)) {
            case "bkash":
            case "16247":
                return "bkash";
            case "nagad":
            case "16167":
                return "nagad";
            default:
                return null;
        }
    }

    public static ParsedPayment parse(String method, String message) {
        ParsedPayment payment = new ParsedPayment();
        if (method == null || message == null) {
            return payment;
        }

        Matcher amount = RECEIVED_AMOUNT.matcher(message);
        Matcher trxId = TRX_ID.matcher(message);
        if (!amount.find() || !trxId.find()) {
            return payment;
        }

        payment.method = method;
        payment.amount = Double.parseDouble(amount.group(1).replace(",", ""));
        payment.trxId = trxId.group(1).toUpperCase(Locale.ROOT);

        Matcher phone = SENDER_PHONE.matcher(message);
        if (phone.find()) {
            payment.senderPhone = phone.group(1);
        }

        payment.isValid = payment.amount > 0;
        return payment;
    }
}
