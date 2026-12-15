import "vue";

declare module "vue" {
    interface ComponentCustomProperties {
        $date(value: unknown): string;
        $datetime(value: unknown): string;
    }
}
