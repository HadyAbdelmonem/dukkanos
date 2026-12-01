import { describe, expect, it, vi } from "vitest";
import { mount } from "@vue/test-utils";
import Enroll from "../Pages/TwoFactor/Enroll.vue";

const mockToCanvas = vi.fn().mockResolvedValue(undefined);
const mockPost = vi.fn();

// jsdom has no canvas 2d context, so the QR renderer is mocked; the
// test proves the component hands the otpauth URL to it.
vi.mock("qrcode", () => ({
    default: { toCanvas: (...args: unknown[]) => mockToCanvas(...args) },
}));

vi.mock("@inertiajs/vue3", () => ({
    useForm: () => ({ code: "", errors: {}, processing: false, post: mockPost }),
    usePage: () => ({
        props: { locale: "ar", dir: "rtl", auth: { user: null }, flash: {} },
    }),
}));

const qrUrl =
    "otpauth://totp/DukkanOS:owner%40example.com?secret=JBSWY3DPEHPK3PXP&issuer=DukkanOS&algorithm=SHA1&digits=6&period=30";

function mountEnroll() {
    return mount(Enroll, {
        props: { qrUrl, secret: "JBSWY3DPEHPK3PXP" },
        global: {
            mocks: { $t: (key: string) => key },
            stubs: { AppLayout: { template: "<div><slot /></div>" } },
        },
    });
}

describe("TwoFactor/Enroll", () => {
    it("renders the qr code from the otpauth url and shows the manual secret", async () => {
        const wrapper = mountEnroll();

        await wrapper.vm.$nextTick();

        expect(mockToCanvas).toHaveBeenCalled();
        const canvas = mockToCanvas.mock.calls[0][0];
        const text = String(mockToCanvas.mock.calls[0][1]);
        expect(canvas).toBe(wrapper.find("canvas").element);
        expect(text).toBe(qrUrl);
        expect(wrapper.text()).toContain("JBSWY3DPEHPK3PXP");
    });

    it("posts the code to the confirm endpoint", async () => {
        const wrapper = mountEnroll();

        await wrapper.find("form").trigger("submit.prevent");

        expect(mockPost).toHaveBeenCalledWith("/two-factor/confirm");
    });
});
