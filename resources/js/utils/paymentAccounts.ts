// Which cash account a payment method's money belongs in, shared by
// PaymentSplitEntry and the POS checkout so the two split UIs can
// never disagree (a cash sale must not land in the InstaPay account
// just because it sorts first).
const TYPE_BY_CODE: Record<string, string> = {
    cash: "cashbox",
    instapay: "instapay",
    vodafone_cash: "vodafone_cash",
    bank: "bank",
    bank_transfer: "bank",
    wallet: "wallet",
    card: "card_clearing",
};

export function accountTypeForMethodCode(code: string | undefined | null): string | undefined {
    return code ? TYPE_BY_CODE[code] : undefined;
}

export interface CashAccountLike {
    id: number;
    type?: string | null;
}

/** The account whose type matches the method, or null when none does. */
export function matchingCashAccount<T extends CashAccountLike>(
    accounts: T[],
    methodCode: string | undefined | null,
): T | null {
    const wanted = accountTypeForMethodCode(methodCode);
    if (wanted === undefined) {
        return null;
    }
    return accounts.find((account) => account.type === wanted) ?? null;
}

/**
 * A split amount the UI may accept: a finite number, above zero, and
 * never above what is still remaining (a hair of float tolerance).
 */
export function isValidSplitAmount(amount: number, remaining: number): boolean {
    return Number.isFinite(amount) && amount > 0 && amount <= remaining + 0.005;
}
